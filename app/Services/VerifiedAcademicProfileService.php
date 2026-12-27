<?php

namespace App\Services;

use App\Enums\AcademicLevel;
use App\Enums\RecordStatus;
use App\Models\AcademicRecord;
use App\Models\Student;
use App\Support\VerifiedAcademicSnapshot;
use Illuminate\Support\Collection;

class VerifiedAcademicProfileService
{
    public function forStudent(Student $student): VerifiedAcademicSnapshot
    {
        return $this->fromRecords($student, $student->academicRecords()->verified()->get());
    }

    /** @param Collection<int, AcademicRecord> $records May include unverified revisions. */
    public function fromRecords(Student $student, Collection $records): VerifiedAcademicSnapshot
    {
        $rows = [];
        foreach ($records as $record) {
            $attributes = $record->getAttributes();
            if ($attributes['status'] === RecordStatus::VERIFIED->value) {
                $rows[] = (object) $attributes;
            }
        }

        return $this->snapshot($student, $rows);
    }

    /** Read only fields used by the snapshot. Keep the verified scope before dropping model hydration. */
    public function forStudents(Collection $students): array
    {
        $rows = AcademicRecord::query()->verified()->whereIn('student_id', $students->pluck('id')->all())
            ->toBase()->get([
                'student_id', 'level', 'semester', 'percentage', 'sgpa', 'cgpa',
                'backlogs_in_term', 'active_backlogs_after_term',
            ]);
        $byStudent = [];
        foreach ($rows as $row) {
            $byStudent[$row->student_id][] = $row;
        }

        $snapshots = [];
        foreach ($students as $student) {
            $id = $student->getKey();
            $snapshots[$id] = $this->snapshot($student, $byStudent[$id] ?? []);
        }

        return $snapshots;
    }

    /** @param list<object> $verified Only VERIFIED rows, in any order. */
    private function snapshot(Student $student, array $verified): VerifiedAcademicSnapshot
    {
        $byKey = [];
        $latest = null;
        $sum = $count = $total = 0;
        foreach ($verified as $row) {
            $byKey[$row->level][$row->semester ?? 0] = $row;
            if ($row->level !== AcademicLevel::DEGREE_SEM->value) {
                continue;
            }
            if ($latest === null || $row->semester > $latest->semester) {
                $latest = $row;
            }
            if ($row->sgpa !== null) {
                $sum += (float) $row->sgpa;
                $count++;
            }
            $total += (int) $row->backlogs_in_term;
        }

        $missing = [];
        foreach ($student->requiredAcademicKeys() as [$level, $semester]) {
            if (! isset($byKey[$level->value][$semester ?? 0])) {
                $missing[] = $level->label($semester);
            }
        }

        $percentage = static fn (string $key): ?float => isset($byKey[$key][0]->percentage)
            ? (float) $byKey[$key][0]->percentage : null;

        return new VerifiedAcademicSnapshot(
            tenthPercentage: $percentage('TENTH'),
            twelfthPercentage: $percentage('TWELFTH'),
            diplomaPercentage: $percentage('DIPLOMA'),
            cgpa: $latest?->cgpa !== null ? (float) $latest->cgpa : ($count ? round($sum / $count, 2) : null),
            activeBacklogs: (int) ($latest->active_backlogs_after_term ?? 0),
            totalBacklogs: $total,
            missing: $missing,
        );
    }
}
