<?php

namespace Tests\Feature;

use App\Enums\AdmissionType;
use App\Models\Placement;
use App\Services\Student\StudentDriveService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesDriveFixtures;
use Tests\TestCase;

class StudentDriveReadinessTest extends TestCase
{
    use CreatesDriveFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpDrives();
        config(['tpms.result_grace_until' => null]);
    }

    public function test_approved_resume_and_passing_thresholds_alone_do_not_enable_submission(): void
    {
        $student = $this->makeReady($this->makeStudent());
        $student->forceFill(['identity_confirmed_at' => null])->save();
        $student->academicRecords()->where('semester', 2)->update(['status' => 'DRAFT']);
        $drive = $this->drive(['min_cgpa' => 7]);
        $this->actingAs($student->user);

        $this->getJson('/api/student/drives')->assertOk()
            ->assertJsonPath('data.0.eligibility.status', 'ELIGIBLE')
            ->assertJsonPath('data.0.can_apply', false)
            ->assertJsonPath('data.0.readiness.status', 'ACTION_REQUIRED')
            ->assertJsonCount(2, 'data.0.readiness.profile_blockers')
            ->assertJsonMissing(['original_name' => 'cv.pdf']);

        $this->get(route('student.drives'))->assertOk()->assertSee('Action required');
        $this->get(route('student.drives', ['ready' => 1]))->assertOk()
            ->assertSee('No drives are ready')->assertDontSee($drive->title);
        foreach (['student.drives.show', 'student.drives.apply'] as $route) {
            $this->get(route($route, $drive))->assertOk()
                ->assertSee(route('student.profile').'#sec-identity')
                ->assertSee(route('student.academic').'#sec-academic')
                ->assertSee('Submit Semester 2 for review.')
                ->assertDontSee('id="confirm-eligibility"', false);
        }

        $this->postJson("/api/student/drives/{$drive->id}/apply")
            ->assertUnprocessable()->assertJsonValidationErrors('profile');
        $this->assertDatabaseCount('applications', 0);
    }

    public function test_pending_and_rejected_records_get_different_actions_for_a_lateral_student(): void
    {
        $student = $this->makeReady($this->makeStudent('LATERAL', AdmissionType::LATERAL, 4));
        $student->academicRecords()->where('level', 'DIPLOMA')->update(['status' => 'PENDING']);
        $student->documents()->where('is_primary', true)->update(['status' => 'PENDING']);
        $drive = $this->drive(['min_diploma_percentage' => 65]);
        $this->actingAs($student->user);

        $this->getJson("/api/student/drives/{$drive->id}")->assertOk()
            ->assertJsonPath('data.readiness.status', 'PENDING')
            ->assertJsonPath('data.can_apply', false);
        $this->get(route('student.drives.apply', $drive))->assertOk()
            ->assertSee('Awaiting verification of Diploma.')
            ->assertSee('Your primary resume is awaiting coordinator approval.')
            ->assertDontSee('Upload marksheets for')
            ->assertDontSee('id="confirm-eligibility"', false);

        $student->documents()->where('is_primary', true)->update([
            'status' => 'REJECTED', 'rejection_reason_code' => 'UNREADABLE',
        ]);
        $this->get(route('student.drives.show', $drive))->assertOk()
            ->assertSee('Action required')->assertSee('replace your primary resume')
            ->assertSee(route('student.documents').'#sec-upload');
    }

    public function test_ready_filter_and_application_history_match_the_api_and_do_not_leak_other_students(): void
    {
        $student = $this->makeReady($this->makeStudent());
        $drive = $this->drive(override: ['title' => 'Open role']);
        $drive->departments()->sync([$this->cse->id]);
        $this->drive(['min_cgpa' => 9], ['title' => 'High threshold']);
        $this->actingAs($student->user);

        $this->get(route('student.drives'))->assertOk()->assertSee('Not eligible')->assertSee('requires at least 9');
        $this->get(route('student.drives', ['ready' => 1]))->assertOk()
            ->assertSee('Open role')->assertDontSee('High threshold')
            ->assertSee(route('student.drives.apply', $drive));
        $this->get(route('student.drives.apply', $drive))->assertOk()
            ->assertSee('id="confirm-eligibility"', false)->assertSee('id="btn-submit-application" disabled', false);
        $this->getJson("/api/student/drives/{$drive->id}")->assertOk()
            ->assertJsonPath('data.can_apply', true)->assertJsonPath('data.readiness.status', 'READY');

        $id = $this->postJson("/api/student/drives/{$drive->id}/apply", $this->consentPayload())->assertCreated()->json('data.id');
        $this->getJson('/api/student/drives')->assertOk()
            ->assertJsonPath('data.0.can_apply', false)->assertJsonPath('data.0.readiness.status', 'APPLIED');
        $this->postJson("/api/student/applications/{$id}/withdraw")->assertOk();
        $this->get(route('student.drives'))->assertOk()->assertSee('Application · Withdrawn');
        $this->get(route('student.drives', ['ready' => 1]))->assertOk()->assertDontSee('Open role');

        // Existing applicants retain history after retargeting. Other students cannot open the drive.
        $drive->departments()->sync([$this->mech->id]);
        $this->get(route('student.drives.apply', $drive))->assertOk()->assertSee('Already applied');
        $this->actingAs($this->makeStudent('OTHER')->user);
        $this->get(route('student.drives.show', $drive))->assertNotFound();
        $this->get(route('student.drives.apply', $drive))->assertNotFound();
        $this->getJson("/api/student/drives/{$drive->id}")->assertNotFound();
    }

    public function test_locks_inactive_companies_and_the_exact_deadline_prevent_submission(): void
    {
        $this->freezeTime();
        $student = $this->makeReady($this->makeStudent());
        $drive = $this->drive();
        $student->forceFill(['profile_locked_at' => now()])->save();
        $this->actingAs($student->user);
        $this->get(route('student.drives.apply', $drive))->assertOk()
            ->assertSee('Profile locked')->assertDontSee('id="confirm-eligibility"', false);
        $this->postJson("/api/student/drives/{$drive->id}/apply")->assertStatus(423);

        $student->forceFill(['profile_locked_at' => null])->save();
        $this->actingAs($student->user->fresh());
        $drive->company->update(['is_active' => false]);
        $this->getJson('/api/student/drives')->assertOk()
            ->assertJsonPath('data.0.can_apply', false)->assertJsonPath('data.0.readiness.status', 'UNAVAILABLE');
        $this->get(route('student.drives.show', $drive))->assertOk()->assertSee('This company is inactive');
        $this->postJson("/api/student/drives/{$drive->id}/apply")->assertConflict();

        $drive->company->update(['is_active' => true]);
        $drive->update(['application_deadline' => now()]);
        $this->get(route('student.drives.apply', $drive))->assertOk()
            ->assertSee('The application deadline has passed.')->assertDontSee('id="confirm-eligibility"', false);
        $this->getJson('/api/student/drives?scope=all')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson("/api/student/drives/{$drive->id}/apply")->assertConflict();
        $this->assertDatabaseCount('applications', 0);
    }

    public function test_each_drive_respects_placed_student_rules_and_the_students_opt_out(): void
    {
        $student = $this->makeReady($this->makeStudent());
        $restricted = $this->drive(override: ['title' => 'First placement only']);
        $open = $this->drive(override: ['title' => 'Open to placed students', 'allow_placed_students' => true]);
        Placement::create([
            'student_id' => $student->id, 'company_id' => $restricted->company_id, 'role_title' => 'Engineer',
            'status' => 'PLACED', 'verified_by' => $this->tpo->id, 'verified_at' => now(),
        ]);

        $this->actingAs($student->user);
        $this->get(route('student.drives', ['ready' => 1]))->assertOk()
            ->assertSee($open->title)->assertDontSee($restricted->title);
        $this->getJson('/api/student/drives')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $open->id)->assertJsonPath('data.0.can_apply', true);

        $student->update(['opted_out_of_placement' => true, 'opt_out_reason' => 'Further studies']);
        $this->actingAs($student->user->fresh());
        $this->get(route('student.drives.show', $open))->assertOk()
            ->assertSee('You have opted out')->assertSee(route('student.profile').'#sec-preferences');
        $this->getJson('/api/student/drives')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson("/api/student/drives/{$open->id}/apply")->assertUnprocessable()
            ->assertJsonValidationErrors('eligibility');
    }

    public function test_a_drive_that_closes_after_review_is_rechecked_before_submission(): void
    {
        $student = $this->makeReady($this->makeStudent());
        $drive = $this->drive();
        $this->actingAs($student->user);
        $this->get(route('student.drives.apply', $drive))->assertOk()->assertSee('Ready to apply');

        $drive->update(['status' => 'CLOSED', 'closed_at' => now()]);
        $this->postJson("/api/student/drives/{$drive->id}/apply")->assertConflict();
        $this->getJson("/api/student/drives/{$drive->id}")->assertOk()
            ->assertJsonPath('data.readiness.status', 'UNAVAILABLE')->assertJsonPath('data.can_apply', false);
        $this->get(route('student.drives.apply', $drive))->assertOk()
            ->assertSee('This drive is not accepting applications.')->assertDontSee('id="confirm-eligibility"', false);
        $this->assertDatabaseCount('applications', 0);
    }

    public function test_the_drive_list_loads_shared_data_once_for_any_number_of_department_drives(): void
    {
        $student = $this->makeReady($this->makeStudent());
        $service = app(StudentDriveService::class);
        $measure = function (int $expected) use ($service, $student): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $this->assertCount($expected, $service->publishedFor($student));

                return count(DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
            }
        };

        $this->drive()->departments()->sync([$this->cse->id]);
        $single = $measure(1);
        foreach (range(1, 5) as $i) {
            $this->drive()->departments()->sync([$this->cse->id]);
        }
        $this->assertSame($single, $measure(6));
    }
}
