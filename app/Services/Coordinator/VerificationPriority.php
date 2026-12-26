<?php

namespace App\Services\Coordinator;

use App\Enums\AcademicLevel;
use App\Enums\RecordStatus;
use App\Models\PlacementDrive;
use App\Models\Student;
use App\Services\EligibilityEngine;
use App\Support\EligibilityResult;
use Illuminate\Database\Eloquent\Builder;

class VerificationPriority
{
    public function __construct(private EligibilityEngine $engine)
    {
    }

    /** Earliest applicable deadline per blocking record, scoped before the queue's 100-item cap. */
    public function forDepartment(int $departmentId, ?int $year): array
    {
        $academic = $documents = [];
        $drives = PlacementDrive::closingWithin(config('tpms.verification_priority_hours'))
            ->visibleToDepartment($departmentId)
            ->when($year, fn ($q) => $q->where('graduation_year', $year))->get();
        $resume = fn ($q) => $q->where('document_type', 'RESUME')->where('is_primary', true)->where('status', 'PENDING');

        foreach ($drives as $drive) {
            $priority = [
                'drive_id' => $drive->id, 'company' => $drive->company->name, 'title' => $drive->title,
                'deadline' => $drive->application_deadline->toIso8601String(),
            ];
            $this->engine->unappliedCandidates($drive)->inDepartment($departmentId)
                ->where(fn ($q) => $q->whereHas('academicRecords', fn ($r) => $r->pendingReview())
                    ->orWhereHas('documents', $resume))
                ->with(['academicRecords' => fn ($q) => $q->live(), 'documents' => $resume])
                ->chunkById(300, function ($students) use ($drive, $priority, &$academic, &$documents) {
                    $results = $this->engine->evaluateMany($students, $drive);
                    foreach ($students as $student) {
                        $result = $results[$student->id];
                        // Lateral entry without a diploma substitution is a hard failure
                        // until a submitted 12th marksheet is verified.
                        $awaitingTwelfth = $student->isLateral()
                            && $result->failedCriteria() === ['min_twelfth_percentage']
                            && $student->academicRecords->contains(fn ($r) => $r->level === AcademicLevel::TWELFTH
                                && $r->status === RecordStatus::PENDING)
                            && ! $student->academicRecords->contains(fn ($r) => $r->level === AcademicLevel::TWELFTH
                                && $r->status === RecordStatus::VERIFIED);
                        if ($result->status === EligibilityResult::NOT_ELIGIBLE && ! $awaitingTwelfth) {
                            continue;
                        }
                        foreach ($student->documents as $resume) {
                            $documents[$resume->id] ??= $priority;
                        }
                        foreach ($this->blockingAcademicIds($student, $result) as $id) {
                            $academic[$id] ??= $priority;
                        }
                    }
                });
        }

        return [$academic, $documents];
    }

    private function blockingAcademicIds(Student $student, EligibilityResult $result): iterable
    {
        $required = $student->requiredAcademicKeys();
        $pending = collect($result->checks)->where('result', 'PENDING')->pluck('criterion');
        $needsTwelfth = $pending->contains('min_twelfth_percentage')
            || in_array('min_twelfth_percentage', $result->failedCriteria(), true);
        $verified = $student->academicRecords->whereStrict('status', RecordStatus::VERIFIED);
        foreach ($student->academicRecords->whereStrict('status', RecordStatus::PENDING) as $record) {
            // A pending revision doesn't displace the verified marks used by the application.
            if ($verified->contains(fn ($v) => $v->level === $record->level && $v->semester === $record->semester)) {
                continue;
            }

            if (in_array([$record->level, $record->semester], $required, true)
                || ($record->level === AcademicLevel::TWELFTH && $needsTwelfth)
                || ($record->level === AcademicLevel::DEGREE_SEM && $pending->contains('min_cgpa'))) {
                yield $record->id;
            }
        }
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
