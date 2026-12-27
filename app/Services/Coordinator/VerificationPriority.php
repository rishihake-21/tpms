<?php

namespace App\Services\Coordinator;

use App\Enums\AcademicLevel;
use App\Models\AcademicRecord;
use App\Models\Application;
use App\Models\Document;
use App\Models\PlacementDrive;
use App\Models\Student;
use App\Services\EligibilityEngine;
use App\Support\EligibilityResult;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class VerificationPriority
{
    public function __construct(private EligibilityEngine $engine)
    {
    }

    /** Earliest applicable deadline per blocking record, before the queue's 100-item cap. */
    public function forDepartment(int $departmentId, ?int $year): array
    {
        $academic = $documents = [];
        $drives = PlacementDrive::closingWithin(config('tpms.verification_priority_hours'))
            ->visibleToDepartment($departmentId)
            ->when($year, fn ($q) => $q->where('graduation_year', $year))->get()
            ->filter(fn ($drive) => in_array($departmentId, $drive->targetDepartmentIds(), true));

        // A cohort shares its records across all closing drives. Keep the query order within each year.
        foreach ($drives->groupBy('graduation_year') as $batch => $targets) {
            Student::query()->inDepartment($departmentId)->availableForPlacement()
                ->where('graduation_year', $batch)
                ->where(fn ($q) => $q->whereHas('academicRecords', fn ($r) => $r->pendingReview())
                    ->orWhereHas('documents', fn ($d) => $this->pendingResumes($d)))
                ->select(['id', 'graduation_year', 'department_id', 'admission_type', 'current_semester', 'opted_out_of_placement'])
                ->chunkById(300, function ($students) use ($targets, &$academic, &$documents) {
                    $this->prioritise($students->keyBy('id'), $targets->keyBy('id'), $academic, $documents);
                });
        }

        return [$academic, $documents];
    }

    private function pendingResumes(Builder $query): Builder
    {
        return $query->where('document_type', 'RESUME')->where('is_primary', true)->where('status', 'PENDING');
    }

    private function prioritise(Collection $students, Collection $drives, array &$academic, array &$documents): void
    {
        $ids = $students->keys()->all();
        $resumes = $this->pendingResumes(Document::query())->whereIn('student_id', $ids)
            ->toBase()->pluck('id', 'student_id')->all();
        $pending = $this->pendingAcademics($students);
        if (! $pending && ! $resumes) {
            return;
        }

        // This fact remains true even after an earlier drive took priority for the same marksheet.
        $awaitingTwelfth = array_filter($pending, fn ($keys) => isset($keys['min_twelfth_percentage']));
        $applied = [];
        foreach (Application::query()->whereIn('student_id', $ids)->whereIn('drive_id', $drives->keys())
            ->toBase()->get(['drive_id', 'student_id']) as $row) {
            $applied[$row->drive_id][$row->student_id] = true;
        }

        foreach ($this->engine->evaluateForDrives($students, $drives) as $driveId => $results) {
            $drive = $drives[$driveId];
            $priority = [
                'drive_id' => $driveId, 'company' => $drive->company->name, 'title' => $drive->title,
                'deadline' => $drive->application_deadline->toIso8601String(),
            ];
            foreach ($results as $id => $result) {
                if (isset($applied[$driveId][$id])) {
                    continue;
                }

                // A lateral entrant's missing 12th can be a hard failure until the pending proof is approved.
                $twelfth = isset($awaitingTwelfth[$id])
                    && $result->failedCriteria() === ['min_twelfth_percentage'];
                if ($result->status === EligibilityResult::NOT_ELIGIBLE && ! $twelfth) {
                    continue;
                }
                if (isset($resumes[$id])) {
                    $documents[$resumes[$id]] = $priority;
                    unset($resumes[$id]);
                }
                if (! isset($pending[$id])) {
                    continue;
                }

                $checks = array_column($result->checks, 'result', 'criterion');
                foreach ($pending[$id] as $criterion => $records) {
                    if ($criterion === 'required' || ($checks[$criterion] ?? null) === 'PENDING'
                        || ($twelfth && $criterion === 'min_twelfth_percentage')) {
                        foreach ($records as $recordId) {
                            $academic[$recordId] = $priority;
                        }
                        unset($pending[$id][$criterion]);
                    }
                }
                if (! $pending[$id]) {
                    unset($pending[$id]);
                }
            }

            if (! $pending && ! $resumes) {
                break;
            }
        }
    }

    /** A pending revision never blocks an application that can use the verified version. */
    private function pendingAcademics(Collection $students): array
    {
        $rows = AcademicRecord::query()->pendingReview()->whereIn('student_id', $students->keys())
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('academic_records as verified')
                ->where('verified.status', 'VERIFIED')
                ->whereColumn('verified.student_id', 'academic_records.student_id')
                ->whereColumn('verified.level', 'academic_records.level')
                ->whereRaw('verified.semester IS NOT DISTINCT FROM academic_records.semester'))
            ->toBase()->get(['id', 'student_id', 'level', 'semester']);

        $required = $pending = [];
        foreach ($rows as $row) {
            $id = $row->student_id;
            $required[$id] ??= $students[$id]->requiredAcademicKeys();
            $level = AcademicLevel::from($row->level);
            $criterion = in_array([$level, $row->semester], $required[$id], true)
                ? 'required'
                : match ($level) {
                    AcademicLevel::TWELFTH => 'min_twelfth_percentage',
                    AcademicLevel::DEGREE_SEM => 'min_cgpa',
                    default => null,
                };
            if ($criterion !== null) {
                $pending[$id][$criterion][] = $row->id;
            }
        }

        return $pending;
    }

    public function order(Builder $query, array $priorities, string $submitted): Builder
    {
        if ($priorities) {
            $times = array_map(fn ($p) => strtotime($p['deadline']), $priorities);
            $query->orderByRaw('(?::jsonb ->> id::text)::bigint ASC NULLS LAST', [json_encode((object) $times, JSON_THROW_ON_ERROR)]);
        }

        return $query->orderBy($submitted)->orderBy('id');
    }
}
