<?php

namespace App\Services;

use App\Models\MasterListEntry;
use App\Models\Program;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class SemesterProgression
{
    public function __construct(private AuditLogger $audit)
    {
    }

    public function preview(int $programId, ?int $departmentId): array
    {
        $program = Program::findOrFail($programId);

        return $this->batches($program, $departmentId)->pluck('summary')->all();
    }

    public function advance(int $programId, ?int $departmentId, int $year, int $from, string $preview, User $actor): array
    {
        return DB::transaction(function () use ($programId, $departmentId, $year, $from, $preview, $actor) {
            $program = Program::query()->lockForUpdate()->findOrFail($programId);
            abort_if($from >= $program->total_semesters, 409, 'This programme has no further semester.');

            $batch = $this->batches($program, $departmentId, $year, $from)->first();
            abort_unless($batch && hash_equals($batch['summary']['preview'], $preview), 409,
                'The batch has changed. Review the updated counts before advancing.');
            $ids = $batch['ids'];
            abort_if(empty($ids), 409, 'There are no eligible students in this batch.');

            $change = ['current_semester' => $from + 1];
            MasterListEntry::query()->whereIntegerInRaw('id', $ids)->update($change);
            Student::query()->whereIntegerInRaw('master_list_id', $ids)->update($change);

            $result = [
                'department_id' => $departmentId,
                'graduation_year' => $year,
                'advanced' => count($ids),
                'current_semester' => $from + 1,
            ];
            $this->audit->record('program.semester_advanced', $program, null,
                ['current_semester' => $from], $change, $actor, $result + ['master_list_ids' => $ids]);

            return $result;
        });
    }

    // Confirmation reads only the selected batch, locking roster rows before profiles
    // in the same order as registration and master-list synchronisation.
    private function batches(Program $program, ?int $departmentId, ?int $year = null, ?int $from = null): Collection
    {
        abort_unless($program->is_active, 409, 'Choose an active programme.');
        $confirming = $from !== null;
        $departments = $program->departments()->where('is_active', true)
            ->when($departmentId, fn ($q) => $q->whereKey($departmentId))
            ->when($confirming, fn ($q) => $q->lockForUpdate())
            ->orderBy('id')->pluck('id');
        abort_if($departmentId && $departments->isEmpty(), 422, 'Choose an active department in this programme.');

        $entries = MasterListEntry::query()->whereIn('department_id', $departments)
            ->when($confirming, fn ($q) => $q->where('graduation_year', $year)
                ->where('current_semester', $from)->lockForUpdate())
            ->orderBy('graduation_year')->orderByDesc('current_semester')->orderBy('id')
            ->toBase()->get(['id', 'department_id', 'graduation_year', 'current_semester', 'claimed_at']);

        $students = Student::query()->whereIntegerInRaw('master_list_id', $entries->pluck('id'))
            ->when($confirming, fn ($q) => $q->lockForUpdate())
            ->orderBy('id')->toBase()
            ->get(['id', 'master_list_id', 'department_id', 'graduation_year', 'current_semester', 'profile_locked_at'])
            ->keyBy('master_list_id');

        return $entries->groupBy(fn ($row) => $row->graduation_year.'-'.$row->current_semester)
            ->map(function ($rows) use ($students, $program, $departmentId) {
                $first = $rows->first();
                $semester = $first->current_semester;
                $next = $semester < $program->total_semesters ? $semester + 1 : null;
                $counts = ['registered' => 0, 'unclaimed' => 0, 'locked' => 0, 'inconsistent' => 0];
                $ids = [];
                $members = [];
                foreach ($rows as $row) {
                    $student = $students->get($row->id);
                    $status = $this->status($row, $student);
                    $counts[$status]++;
                    if ($next && in_array($status, ['registered', 'unclaimed'], true)) {
                        $ids[] = $row->id;
                    }
                    $members[] = [$row->id, $row->department_id, $student?->id, $status];
                }

                $summary = [
                    'graduation_year' => $first->graduation_year,
                    'current_semester' => $semester,
                    'next_semester' => $next,
                    'total' => $rows->count(),
                    'eligible' => count($ids),
                ] + $counts;
                // Bind the confirmation to the exact members, even if totals stay unchanged.
                $summary['preview'] = hash_hmac('sha256', json_encode([
                    $program->id, $program->total_semesters, $departmentId, $summary, $members,
                ], JSON_THROW_ON_ERROR), config('app.key'));

                return compact('summary', 'ids');
            });
    }

    private function status(object $row, ?object $student): string
    {
        if (! $student) {
            return $row->claimed_at === null ? 'unclaimed' : 'inconsistent';
        }
        if ($row->claimed_at === null || $row->department_id !== $student->department_id
            || $row->graduation_year !== $student->graduation_year || $row->current_semester !== $student->current_semester) {
            return 'inconsistent';
        }

        return $student->profile_locked_at === null ? 'registered' : 'locked';
    }
}
