<?php

namespace Tests\Feature;

use App\Enums\AdmissionType;
use App\Jobs\NotifyEligibleStudents;
use App\Jobs\SendStudentNoticeMail;
use App\Mail\StudentUpdate;
use App\Models\Application;
use App\Services\Coordinator\VerificationPriority;
use App\Services\EligibilityEngine;
use App\Services\StudentReminders;
use App\Services\VerifiedAcademicProfileService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\CreatesDriveFixtures;
use Tests\TestCase;

class PlacementPerformanceTest extends TestCase
{
    use CreatesDriveFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpDrives();
        $this->freezeTime();
        config(['tpms.result_grace_until' => null, 'tpms.verification_priority_hours' => 72]);
    }

    public function test_priority_shares_queries_but_excludes_applications_per_drive(): void
    {
        $student = $this->makeReady($this->makeStudent());
        $resume = $student->documents()->where('is_primary', true)->firstOrFail();
        $resume->update(['status' => 'PENDING']);
        $first = $this->drive([], ['application_deadline' => now()->addHour()]);
        $first->departments()->sync([$this->cse->id]);
        Application::create([
            'drive_id' => $first->id, 'student_id' => $student->id, 'stage' => 'WITHDRAWN',
            'applied_at' => now(), 'stage_updated_at' => now(), 'data_snapshot' => [],
        ]);
        $service = app(VerificationPriority::class);
        $measure = function () use ($service) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                [, $docs] = $service->forDepartment($this->cse->id, 2029);

                return [$docs, count(DB::getQueryLog())];
            } finally {
                DB::disableQueryLog();
            }
        };
        [$none, $queries] = $measure();
        $this->assertSame([], $none);

        $this->drive(['min_cgpa' => 9], ['application_deadline' => now()->addHours(2)]);
        $match = $this->drive([], ['application_deadline' => now()->addHours(3)]);
        $this->drive([], ['application_deadline' => now()->addHours(4)]);
        [$docs, $moreQueries] = $measure();
        $this->assertSame($match->id, $docs[$resume->id]['drive_id']);
        $this->assertSame($queries, $moreQueries);
    }

    public function test_priority_is_per_record_for_lateral_entry_and_excludes_pending_revisions(): void
    {
        $student = $this->makeReady($this->makeStudent('LAT', AdmissionType::LATERAL, 3));
        $student->documents()->where('is_primary', true)->update(['status' => 'PENDING']);
        $twelfth = $this->verified($student, 'TWELFTH', null, ['percentage' => 80]);
        $twelfth->update(['status' => 'PENDING']);
        $tenth = $student->academicRecords()->where('level', 'TENTH')->firstOrFail();
        $revision = $tenth->replicate();
        $revision->fill(['status' => 'PENDING', 'version' => 2, 'supersedes_id' => $tenth->id])->save();

        $semester = $this->verified($student, 'DEGREE_SEM', 3, ['sgpa' => 8]);
        $semester->update(['status' => 'PENDING']);
        $early = $this->drive([], ['application_deadline' => now()->addHour()]);
        $later = $this->drive(['min_twelfth_percentage' => 60, 'diploma_counts_as_twelfth' => false],
            ['application_deadline' => now()->addHours(3)]);
        $last = $this->drive(['min_twelfth_percentage' => 60, 'diploma_counts_as_twelfth' => false, 'min_cgpa' => 7],
            ['application_deadline' => now()->addHours(5)]);
        [$academic, $docs] = app(VerificationPriority::class)->forDepartment($this->cse->id, null);
        $this->assertArrayNotHasKey($revision->id, $academic);
        $this->assertSame($last->id, $academic[$semester->id]['drive_id']);
        $this->assertSame($later->id, $academic[$twelfth->id]['drive_id']);
        $this->assertSame($early->id, array_values($docs)[0]['drive_id']);
    }

    public function test_batch_matches_single_checks_with_missing_and_out_of_order_results(): void
    {
        $student = $this->makeReady($this->makeStudent('GPA', semester: 4));
        $student->academicRecords()->where('semester', 3)->update(['status' => 'PENDING', 'cgpa' => 10]);
        $student->academicRecords()->where('semester', 2)->update([
            'cgpa' => null, 'sgpa' => 7, 'backlogs_in_term' => 2, 'active_backlogs_after_term' => 1,
        ]);
        $student->academicRecords()->where('semester', 1)->update(['backlogs_in_term' => 1]);
        $student->setRelation('academicRecords', $student->academicRecords()->orderByDesc('semester')->get());
        $service = app(VerifiedAcademicProfileService::class);
        $group = collect([$student]);
        $batch = $service->forStudents($group)[$student->id];
        $this->assertSame($service->fromRecords($student, $student->academicRecords)->toArray(), $batch->toArray());
        $this->assertSame([7.5, 1, 3, ['Semester 3']], [$batch->cgpa, $batch->activeBacklogs, $batch->totalBacklogs, $batch->missing]);

        $engine = app(EligibilityEngine::class);
        $drives = [$this->drive(['min_cgpa' => 8]), $this->drive(['max_active_backlogs' => 1])];
        foreach ($engine->evaluateForDrives($group, $drives) as $id => $results) {
            $drive = collect($drives)->firstWhere('id', $id);
            $this->assertSame($engine->evaluate($student, $drive)->toArray(), $results[$student->id]->toArray());
        }
        $this->assertSame([], $engine->evaluateMany(collect(), $drives[0]));
    }

    public function test_mail_worker_rechecks_current_targets_deadlines_and_account_without_caching(): void
    {
        Mail::fake();
        config(['queue.default' => 'database']);
        $student = $this->makeReady($this->makeStudent());
        $drive = $this->drive();
        $drive->departments()->sync([$this->cse->id]);
        (new NotifyEligibleStudents($drive->id))->handle(app(EligibilityEngine::class));
        $job = new SendStudentNoticeMail($student->user->notifications()->sole()->id);
        $reminders = app(StudentReminders::class);
        DB::flushQueryLog();
        DB::enableQueryLog();
        try {
            $job->handle($reminders);
            $this->assertLessThanOrEqual(3, count(DB::getQueryLog()));
        } finally {
            DB::disableQueryLog();
        }
        Mail::assertSent(StudentUpdate::class, 1);
        $drive->departments()->sync([$this->mech->id]);
        $job->handle($reminders);
        $drive->departments()->sync([$this->cse->id]);
        $student->user->update(['is_active' => false]);
        $job->handle($reminders);
        $student->user->update(['is_active' => true]);
        $drive->update(['application_deadline' => now()]);
        $job->handle($reminders);
        Mail::assertSent(StudentUpdate::class, 1);
    }
}
