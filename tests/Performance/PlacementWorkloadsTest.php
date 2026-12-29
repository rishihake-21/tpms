<?php

namespace Tests\Performance;

use App\Http\Controllers\Tpo\DriveEligibilityController;
use App\Jobs\NotifyEligibleStudents;
use App\Jobs\SendStudentNoticeMail;
use App\Mail\StudentUpdate;
use App\Services\Coordinator\VerificationQueueService;
use App\Services\EligibilityEngine;
use App\Services\StudentReminders;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\CreatesDriveFixtures;
use Tests\TestCase;

/** Opt-in PostgreSQL benchmark. Run on a migrated, empty test database, outside the normal suite. */
class PlacementWorkloadsTest extends TestCase
{
    use CreatesDriveFixtures, DatabaseTransactions;

    private int $queries = 0;
    private int $size;

    public function test_placement_workloads(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('pgsql', DB::getDriverName());
        foreach (['students', 'jobs', 'notifications'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        config(['queue.default' => 'database', 'tpms.result_grace_until' => null, 'tpms.verification_priority_hours' => 72]);
        $this->freezeTime();
        $this->setUpDrives();
        $this->size = (int) (getenv('TPMS_BENCH_SIZE') ?: 2000);
        $this->assertTrue($this->size >= 400 && $this->size <= 20000 && $this->size % 2 === 0);
        $this->seedCohort();
        $coordinator = $this->makeCoordinator();
        $request = Request::create('/api/coordinator/verification-queue');
        $request->setUserResolver(fn () => $coordinator);
        $queue = app(VerificationQueueService::class);
        $summary = app(DriveEligibilityController::class);
        $engine = app(EligibilityEngine::class);
        $reminders = app(StudentReminders::class);
        $drives = [];
        foreach (range(1, 5) as $i) {
            $drive = $this->drive(['min_cgpa' => 7, 'min_tenth_percentage' => 60, 'max_active_backlogs' => 0],
                ['application_deadline' => now()->addHours(10 * $i)]);
            $drive->departments()->sync([$this->cse->id]);
            $drives[] = $drive;
        }
        $driveId = $drives[0]->id;
        $publish = new NotifyEligibleStudents($driveId);
        DB::listen(function () {
            $this->queries++;
        });

        // One warm-up, then five measured passes. Rollback restores a fresh publication each time.
        $this->measure('queue', function () use ($queue, $request, $driveId) {
            $response = $queue->queue($request);
            foreach (['academic_records', 'documents'] as $type) {
                $this->assertCount(100, $response[$type]);
                $this->assertSame([$driveId], $response[$type]->pluck('priority_drive.drive_id')->unique()->values()->all());
            }
        });
        $this->measure('summary', function () use ($summary, $driveId) {
            $data = $summary->summary($driveId)->getData(true)['data'];
            $this->assertSame([$this->size, intdiv($this->size, 2), intdiv($this->size, 2), 0], [
                $data['candidates'], $data['eligible'], $data['verification_pending'], $data['not_eligible'],
            ]);
        });
        $this->measure('publish', function () use ($publish, $engine) {
            $publish->handle($engine);
        }, function () {
            DB::beginTransaction();
        }, function () {
            $this->assertDatabaseCount('jobs', $this->size);
            $this->assertDatabaseCount('notifications', $this->size);
            DB::rollBack();
        });

        $publish->handle($engine);
        $jobs = DB::table('notifications')->orderBy('notifiable_id')->limit(200)->pluck('id')
            ->map(fn ($id) => new SendStudentNoticeMail($id));
        $this->measure('mail', function () use ($jobs, $reminders) {
            foreach ($jobs as $job) {
                $job->handle($reminders);
            }
        }, fn () => Mail::fake(), fn () => Mail::assertSent(StudentUpdate::class, 200));
    }

    private function measure(string $path, callable $work, ?callable $before = null, ?callable $after = null): void
    {
        $times = $counts = [];
        for ($i = 0; $i <= 5; $i++) {
            if ($before) {
                $before();
            }
            gc_collect_cycles();
            $this->queries = 0;
            $start = hrtime(true);
            $work();
            $elapsed = (hrtime(true) - $start) / 1e6;
            if ($i) {
                $times[] = round($elapsed, 1);
                $counts[] = $this->queries;
            }
            if ($after) {
                $after();
            }
        }
        fwrite(STDOUT, json_encode(['path' => $path, 'ms' => $times, 'sql' => $counts]).PHP_EOL);
    }

    private function seedCohort(): void
    {
        DB::statement("INSERT INTO users (name, email, password, role, is_active, email_verified_at)
            SELECT 'Bench' || n, n || '@bench.test', 'disabled', 'student', true, now()
            FROM generate_series(1,?::int) AS n", [$this->size]);
        DB::statement("INSERT INTO student_master_list (university_id, full_name, department_id, branch_id, division_id,
                admission_type, admission_year, graduation_year, current_semester, claimed_at)
            SELECT name, name, ?, ?, ?, 'REGULAR', 2026, 2029, 5, now() FROM users WHERE email LIKE '%@bench.test'",
            [$this->cse->id, $this->cseBranch->id, $this->cseDivision->id]);
        DB::statement("INSERT INTO students (user_id, master_list_id, university_id, full_name, department_id, branch_id,
                division_id, admission_type, admission_year, graduation_year, current_semester)
            SELECT u.id, m.id, m.university_id, m.full_name, m.department_id, m.branch_id, m.division_id,
                m.admission_type, m.admission_year, m.graduation_year, m.current_semester
            FROM student_master_list m JOIN users u ON m.university_id = u.name WHERE u.email LIKE '%@bench.test'");
        DB::statement("INSERT INTO documents (uuid, student_id, document_type, disk, path, original_name, mime_type,
                size_bytes, sha256, uploaded_by, status, is_primary, reviewed_by, reviewed_at, created_at)
            SELECT gen_random_uuid(), id, CASE n WHEN 0 THEN 'RESUME' WHEN 1 THEN 'MARKSHEET_10TH'
                WHEN 2 THEN 'MARKSHEET_12TH' ELSE 'MARKSHEET_SEMESTER' END,
                'tpms_test', id || '/' || n, 'test.pdf', 'application/pdf', 100, repeat('a',64), user_id,
                CASE WHEN n = 0 OR (n = 1 AND id % 2 = 0) THEN 'PENDING' ELSE 'APPROVED' END,
                n = 0, ?, now(), now()
            FROM students CROSS JOIN generate_series(0,6) AS n", [$this->tpo->id]);
        DB::statement("INSERT INTO academic_records (student_id, document_id, level, semester, status, percentage,
                sgpa, cgpa, backlogs_in_term, active_backlogs_after_term, reviewed_by, reviewed_at, submitted_at)
            SELECT student_id, id, CASE document_type WHEN 'MARKSHEET_10TH' THEN 'TENTH'
                WHEN 'MARKSHEET_12TH' THEN 'TWELFTH' ELSE 'DEGREE_SEM' END,
                CASE WHEN document_type = 'MARKSHEET_SEMESTER' THEN split_part(path, '/', 2)::int - 2 END,
                CASE WHEN status = 'APPROVED' THEN 'VERIFIED' ELSE 'PENDING' END,
                CASE WHEN document_type <> 'MARKSHEET_SEMESTER' THEN 80 END,
                CASE WHEN document_type = 'MARKSHEET_SEMESTER' THEN 8 END,
                CASE WHEN document_type = 'MARKSHEET_SEMESTER' THEN 8 END, 0, 0, ?, now(), now()
            FROM documents WHERE document_type <> 'RESUME'", [$this->tpo->id]);
    }
}
