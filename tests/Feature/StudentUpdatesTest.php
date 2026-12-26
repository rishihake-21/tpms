<?php

namespace Tests\Feature;

use App\Jobs\NotifyEligibleStudents;
use App\Jobs\SendStudentNoticeMail;
use App\Mail\StudentUpdate;
use App\Models\Application;
use App\Notifications\RecordReviewed;
use App\Services\EligibilityEngine;
use App\Services\StudentReminders;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\Support\CreatesDriveFixtures;
use Tests\TestCase;

class StudentUpdatesTest extends TestCase
{
    use CreatesDriveFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpDrives();
        $this->freezeTime();
        Mail::fake();
    }

    public function test_publication_and_rejection_mail_are_selective_and_preserve_portal_updates(): void
    {
        $student = $this->makeReady($this->makeStudent());
        $this->makeReady($this->makeStudent('LOW'), 5);
        $drive = $this->drive();
        $job = new NotifyEligibleStudents($drive->id);
        $job->handle(app(EligibilityEngine::class));
        $job->handle(app(EligibilityEngine::class));
        $student->user->notify(new RecordReviewed('Resume', 'APPROVED'));
        $student->user->notify(new RecordReviewed('Resume', 'REJECTED', null, 'Private details'));
        $student->user->forceFill(['email_verified_at' => null])->save();
        $student->user->notify(new RecordReviewed('Other', 'REJECTED'));

        $this->assertCount(4, $student->user->notifications);
        Mail::assertSent(StudentUpdate::class, 2);
        Mail::assertSent(StudentUpdate::class, fn ($m) => $m->hasTo($student->user->email)
            && str_contains($m->render(), route('student.drives.show', $drive)));
        Mail::assertSent(StudentUpdate::class, fn ($m) => isset($m->notice['decision'])
            && ! str_contains($m->render(), 'Private details'));
    }

    public function test_published_notices_and_database_mail_jobs_are_persisted_once(): void
    {
        config(['queue.default' => 'database']);
        $student = $this->makeReady($this->makeStudent());
        $job = new NotifyEligibleStudents($this->drive()->id);
        $job->handle(app(EligibilityEngine::class));
        $job->handle(app(EligibilityEngine::class));
        $notice = $student->user->notifications()->sole();
        $payload = \Illuminate\Support\Facades\DB::table('jobs')->sole()->payload;
        $this->assertStringContainsString($notice->id, $payload);
        $this->assertStringNotContainsString($student->user->email, $payload);
        Mail::assertNothingSent();
    }

    public function test_only_eligible_non_applicants_are_reminded_once_per_deadline(): void
    {
        $target = $this->makeReady($this->makeStudent());
        $applicant = $this->makeReady($this->makeStudent('APPLIED'));
        $this->makeReady($this->makeStudent('LOW'), 5);
        $this->makeStudent('PENDING');
        $drive = $this->drive(override: ['application_deadline' => now()->addHours(23)]);
        $this->drive();
        $this->drive(override: ['application_deadline' => now()->subMinute()]);
        $this->actingAs($applicant->user)->postJson("/api/student/drives/$drive->id/apply", $this->consentPayload())->assertCreated();

        $this->artisan('tpms:reminders')->assertSuccessful();
        $this->artisan('tpms:reminders')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 1);
        $notice = $target->user->notifications()->sole();
        $this->assertSame('drive_reminder', $notice->data['kind']);
        Mail::assertSent(StudentUpdate::class, 1);
        $this->actingAs($target->user)->postJson("/api/student/drives/$drive->id/apply", $this->consentPayload())->assertCreated();
        (new SendStudentNoticeMail($notice->id))->handle(app(StudentReminders::class));
        Mail::assertSent(StudentUpdate::class, 1);
    }

    public function test_individual_and_bulk_changes_both_send_stage_email(): void
    {
        $drive = $this->drive();
        $student = $this->makeStudent();
        $app = Application::create([
            'drive_id' => $drive->id, 'student_id' => $student->id, 'stage' => 'APPLIED',
            'applied_at' => now(), 'stage_updated_at' => now(), 'data_snapshot' => [],
        ]);
        $this->actingAs($this->tpo);
        $this->postJson("/api/tpo/drives/$drive->id/applications/bulk-stage", [
            'application_ids' => [$app->id], 'stage' => 'SHORTLISTED',
        ])->assertOk();
        $this->postJson("/api/tpo/applications/$app->id/stage", ['stage' => 'TECHNICAL'])->assertOk();
        Mail::assertSent(StudentUpdate::class, 2);
        Mail::assertSent(StudentUpdate::class, fn ($m) => $m->notice['stage'] === 'SHORTLISTED');
        Mail::assertSent(StudentUpdate::class, fn ($m) => $m->notice['stage'] === 'TECHNICAL');
    }

    public function test_coordinator_prioritises_blocking_items_only_for_relevant_drives(): void
    {
        $other = $this->makeReady($this->makeStudent('OTHER'), 5);
        $student = $this->makeReady($this->makeStudent());
        foreach ([$other, $student] as $s) {
            $s->academicRecords()->where('level', 'TENTH')->update(['status' => 'PENDING', 'submitted_at' => $s->is($other) ? now()->subDay() : now()]);
            $s->documents()->where('document_type', 'RESUME')->update([
                'status' => 'PENDING', 'created_at' => $s->is($other) ? now()->subDay() : now(),
            ]);
        }
        $this->drive(['min_cgpa' => 7], ['application_deadline' => now()->addHours(30)]);
        $soon = $this->drive(['min_cgpa' => 7], ['application_deadline' => now()->addHours(4)]);
        $this->drive([], ['application_deadline' => now()->addHour()], [$this->mechBranch]);
        $coordinator = $this->makeCoordinator();
        \App\Models\Coordinator::create(['user_id' => $coordinator->id, 'department_id' => $this->cse->id, 'active_from' => today()]);
        $this->actingAs($coordinator);
        $this->get(route('coordinator.queue'))->assertOk()->assertSee('Drive deadline');
        $queue = '/api/coordinator/verification-queue';
        $this->getJson($queue)->assertOk()
            ->assertJsonPath('academic_records.0.student.id', $student->id)
            ->assertJsonPath('academic_records.0.priority_drive.drive_id', $soon->id)
            ->assertJsonPath('academic_records.1.priority_drive', null)
            ->assertJsonPath('documents.0.priority_drive.drive_id', $soon->id)
            ->assertJsonPath('documents.1.priority_drive', null);
        $this->getJson($queue.'?graduation_year=2030')->assertJsonCount(0, 'documents');
        $this->travel(31)->hours();
        $this->getJson($queue)->assertJsonPath('academic_records.0.student.id', $other->id)
            ->assertJsonPath('documents.0.student.id', $other->id)
            ->assertJsonPath('documents.0.priority_drive', null);
    }

    public function test_signed_email_verification_is_required_to_apply_and_bound_to_user_and_email(): void
    {
        Notification::fake();
        $student = $this->makeReady($this->makeStudent());
        $user = $student->user;
        $user->update(['email' => 'new@college.test']);
        $drive = $this->drive();
        $this->actingAs($user)->get(route('student.dashboard'))->assertOk()->assertSee('Resend verification link');
        $this->postJson("/api/student/drives/$drive->id/apply", $this->consentPayload())->assertForbidden();
        $this->post(route('verification.send'))->assertRedirect();
        Notification::assertSentTo($user, VerifyEmail::class);
        $link = fn ($email, $expires) => URL::temporarySignedRoute('verification.verify', $expires, [
            'id' => $user->id, 'hash' => sha1($email),
        ]);
        $this->get($link('old@college.test', now()->addHour()))->assertForbidden();
        $this->get($link($user->email, now()->subHour()))->assertForbidden();
        $this->get($link($user->email, now()->addHour()))->assertRedirect(route('student.dashboard'));
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
        $this->postJson("/api/student/drives/$drive->id/apply", $this->consentPayload())->assertCreated();
    }

    public function test_scan_precedes_storage_and_import_and_rejects_threats_and_scanner_failure(): void
    {
        config(['tpms.scan_uploads' => true]);
        Process::fake(['*' => Process::sequence([
            Process::result(exitCode: 1), Process::result(exitCode: 2), Process::result(exitCode: 1), Process::result(),
        ])]);
        $student = $this->makeStudent();
        $upload = fn () => $this->actingAs($student->user)->postJson('/api/student/documents', [
            'document_type' => 'RESUME', 'document' => $this->pdf(),
        ]);
        $upload()->assertUnprocessable()->assertJsonValidationErrors('document');
        $upload()->assertStatus(503);
        $this->assertDatabaseCount('documents', 0);
        $this->assertSame([], Storage::disk('tpms_test')->allFiles());
        $this->actingAs($this->tpo)->postJson('/api/master-list/import', [
            'file' => UploadedFile::fake()->createWithContent('roster.csv', "id,name\n1,Test"),
        ])->assertUnprocessable()->assertJsonValidationErrors('file');
        $upload()->assertCreated();
        Process::assertRanTimes(fn ($process) => $process->command[0] === 'clamscan', 4);
    }
}
