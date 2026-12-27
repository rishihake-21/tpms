<?php

namespace App\Services;

use App\Enums\PlacementStatus;
use App\Models\PlacementDrive;
use App\Models\PlacementPolicy;
use App\Models\Student;
use App\Support\DriveCriteria;
use App\Support\EligibilityResult;
use App\Support\VerifiedAcademicSnapshot;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Pure rule check: student x drive -> EligibilityResult (with a reason for every failed or unverified criterion).
 *
 *  - Uses VERIFIED academic values only (via VerifiedAcademicProfileService).
 *  - Placement drives target departments and automatically cover all divisions within each selected department.
 *  - Only criteria the drive actually sets are checked; a drive that only needs CGPA does not wait for 10th.
 *  - Never frozen: callers evaluate when a student views a drive and again when they apply.
 *  - Lateral entry: min 12th falls back to the diploma percentage (drive_eligibility.diploma_counts_as_twelfth);
 *    a min diploma % does not apply to regular students.
 *  - Profile completeness (identity confirmed, approved resume) is NOT part of this; ApplicationService checks it at apply time.
 */
class EligibilityEngine
{
    public function __construct(private VerifiedAcademicProfileService $academics, private PlacementPolicyService $policies)
    {
    }

    public function evaluate(Student $student, PlacementDrive $drive): EligibilityResult
    {
        $records = $student->relationLoaded('academicRecords')
            ? $student->academicRecords
            : $student->academicRecords()->verified()->get();

        $snapshot = $this->academics->fromRecords($student, $records);

        return $this->evaluateWithSnapshot($student, $drive, $snapshot);
    }

    public function evaluateWithSnapshot(Student $student, PlacementDrive $drive, VerifiedAcademicSnapshot $snapshot, bool $lockPolicy = false): EligibilityResult
    {
        $drive->loadMissing(['eligibility', 'branches', 'departments']);

        $policy = PlacementPolicy::current($lockPolicy);
        $active = $this->policies->activeByStudent([$student->id])->get($student->id, collect());

        return $this->check($student, new DriveCriteria($drive), $snapshot, $policy, $active);
    }

    /**
     * One student's drive list uses one placement lookup and one verified snapshot.
     *
     * @param  Collection<int, PlacementDrive>  $drives  Drives with eligibility and targets loaded.
     * @return array<int, EligibilityResult>  Keyed by drive ID.
     */
    public function evaluateDrives(Student $student, Collection $drives, VerifiedAcademicSnapshot $snapshot): array
    {
        $policy = PlacementPolicy::current();
        $active = $this->policies->activeByStudent([$student->id])->get($student->id, collect());

        $results = [];
        foreach ($drives as $drive) {
            $results[$drive->id] = $this->check($student, new DriveCriteria($drive), $snapshot, $policy, $active);
        }

        return $results;
    }

    /**
     * Load academics, the policy and active offers once per batch.
     *
     * @param  Collection<int, Student>  $students
     * @return array<int, EligibilityResult>  keyed by student id
     */
    public function evaluateMany(Collection $students, PlacementDrive $drive): array
    {
        return $this->evaluateForDrives($students, [$drive])->current() ?? [];
    }

    /**
     * Evaluate a cohort against successive drives without rereading its records.
     * Yield one drive at a time so consumers can stop at the earliest relevant deadline.
     *
     * @param Collection<int, Student> $students
     * @param iterable<PlacementDrive> $drives
     * @return \Generator<int, array<int, EligibilityResult>>
     */
    public function evaluateForDrives(Collection $students, iterable $drives): \Generator
    {
        if ($students->isEmpty()) {
            return;
        }

        $snapshots = $this->academics->forStudents($students);
        $policy = PlacementPolicy::current();
        $active = $this->policies->activeByStudent(array_keys($snapshots));
        $none = collect();

        foreach ($drives as $drive) {
            $drive->loadMissing(['eligibility', 'branches', 'departments']);
            $criteria = new DriveCriteria($drive);
            $results = [];
            foreach ($students as $student) {
                $id = $student->getKey();
                $results[$id] = $this->check($student, $criteria, $snapshots[$id], $policy, $active->get($id, $none));
            }

            yield $drive->id => $results;
        }
    }

    public function unappliedCandidates(PlacementDrive $drive): Builder
    {
        return $this->candidateQuery($drive)->availableForPlacement()
            ->whereDoesntHave('applications', fn ($q) => $q->where('drive_id', $drive->id));
    }

    /** Students a drive is aimed at: its graduation year and every division in its target departments. */
    public function candidateQuery(PlacementDrive $drive): Builder
    {
        // A single-recipient check can query the modern pivot without hydrating both target lists.
        // Preserve legacy branch mappings when the drive has no explicit departments.
        $departmentIds = ($drive->departments_exists ?? false)
            ? $drive->departments()->select('departments.id')->getQuery()
            : $drive->targetDepartmentIds();

        return Student::query()
            ->where('graduation_year', $drive->graduation_year)
            ->whereIn('department_id', $departmentIds);
    }

    // ------------------------------------------------------------------------------------------------

    private function check(Student $student, DriveCriteria $drive, VerifiedAcademicSnapshot $snap, PlacementPolicy $policy, Collection $active): EligibilityResult
    {
        $checks = [];
        $year = $student->graduation_year;
        $department = $student->department_id;
        $optedOut = (bool) $student->opted_out_of_placement;

        $checks[] = $this->boolean('graduation_year', 'Graduation year', $drive->graduation_year, $year,
            (int) $year === (int) $drive->graduation_year,
            'This drive is for the ' . $drive->graduation_year . ' batch.');
        $checks[] = $this->boolean('department', 'Department', null, $department,
            in_array((int) $department, $drive->departmentIds, true),
            'Your department is not targeted by this drive.');
        $checks[] = $this->boolean('placement_opt_out', 'Placement opt-out', false, $optedOut,
            ! $optedOut,
            'You have opted out of campus placements.');
        if (! $drive->allow_placed_students) {
            $placed = $active->contains('status', PlacementStatus::PLACED);
            $checks[] = $this->boolean('already_placed', 'Already placed', false, $placed, ! $placed,
                'You are already placed, and this drive does not accept placed students.');
        }

        if ($policy->mode !== PlacementPolicy::DRIVE_ONLY) {
            $decision = $this->policies->decide($policy, $active, $drive->company_id, $drive->ctc_lpa);
            $checks[] = $this->result('placement_policy', 'University offer policy', null, $active->count(),
                $decision['allowed'] ? 'PASS' : 'FAIL', $decision['message']) + ['policy_version' => $policy->version];
        }

        $e = $drive->eligibility;
        if ($e !== null) {
            $semestersUnverified = false;
            foreach ($snap->missing as $label) {
                if (str_starts_with($label, 'Semester')) {
                    $semestersUnverified = true;
                    break;
                }
            }

            if ($e->min_cgpa !== null) {
                $checks[] = $this->threshold('min_cgpa', 'CGPA', (float) $e->min_cgpa, $snap->cgpa, 'no verified semester result yet');
            }
            if ($e->min_tenth_percentage !== null) {
                $checks[] = $this->threshold('min_tenth_percentage', '10th %', (float) $e->min_tenth_percentage, $snap->tenthPercentage, '10th marksheet not verified yet');
            }
            if ($e->min_twelfth_percentage !== null) {
                $checks[] = $this->twelfth($student, $snap, $e);
            }
            if ($e->min_diploma_percentage !== null) {
                $checks[] = $student->isLateral()
                    ? $this->threshold('min_diploma_percentage', 'Diploma %', (float) $e->min_diploma_percentage, $snap->diplomaPercentage, 'diploma marksheet not verified yet')
                    : $this->result('min_diploma_percentage', 'Diploma %', (float) $e->min_diploma_percentage, null, 'NA', null);
            }
            if ($e->max_active_backlogs !== null) {
                $checks[] = $this->maximum('max_active_backlogs', 'Active backlogs', (int) $e->max_active_backlogs, $snap->activeBacklogs, $semestersUnverified);
            }
            if ($e->max_total_backlogs !== null) {
                $checks[] = $this->maximum('max_total_backlogs', 'Total backlogs', (int) $e->max_total_backlogs, $snap->totalBacklogs, $semestersUnverified);
            }
        }

        $results = array_column($checks, 'result');
        $status = match (true) {
            in_array('FAIL', $results, true) => EligibilityResult::NOT_ELIGIBLE,
            in_array('PENDING', $results, true) => EligibilityResult::PENDING,
            default => EligibilityResult::ELIGIBLE,
        };

        return new EligibilityResult($status, $checks);
    }

    private function twelfth(Student $student, VerifiedAcademicSnapshot $snap, $e): array
    {
        $required = (float) $e->min_twelfth_percentage;

        if ($snap->twelfthPercentage !== null) {
            return $this->threshold('min_twelfth_percentage', '12th %', $required, $snap->twelfthPercentage, '');
        }
        if (! $student->isLateral()) {
            return $this->threshold('min_twelfth_percentage', '12th %', $required, null, '12th marksheet not verified yet');
        }
        if ($e->diploma_counts_as_twelfth) {
            return $this->threshold('min_twelfth_percentage', '12th % (diploma accepted)', $required, $snap->diplomaPercentage, 'diploma marksheet not verified yet');
        }

        return $this->result('min_twelfth_percentage', '12th %', $required, null, 'FAIL',
            '12th marks are required for this drive and cannot be replaced by a diploma.');
    }

    private function threshold(string $criterion, string $label, float $required, ?float $actual, string $pendingText): array
    {
        if ($actual === null) {
            return $this->result($criterion, $label, $required, null, 'PENDING', "{$label}: {$pendingText}.");
        }
        if (round($actual, 2) >= round($required, 2)) {
            return $this->result($criterion, $label, $required, $actual, 'PASS', null);
        }

        return $this->result($criterion, $label, $required, $actual, 'FAIL',
            "{$label} is {$actual}; the drive requires at least {$required}.");
    }

    private function maximum(string $criterion, string $label, int $max, int $actual, bool $unverified): array
    {
        if ($unverified) {
            return $this->result($criterion, $label, $max, null, 'PENDING', "{$label}: semester results are not all verified yet.");
        }
        if ($actual <= $max) {
            return $this->result($criterion, $label, $max, $actual, 'PASS', null);
        }

        return $this->result($criterion, $label, $max, $actual, 'FAIL', "{$label}: you have {$actual}; the drive allows at most {$max}.");
    }

    private function boolean(string $criterion, string $label, mixed $required, mixed $actual, bool $passed, string $failMessage): array
    {
        return $this->result($criterion, $label, $required, $actual, $passed ? 'PASS' : 'FAIL', $passed ? null : $failMessage);
    }

    private function result(string $criterion, string $label, mixed $required, mixed $actual, string $result, ?string $message): array
    {
        return compact('criterion', 'label', 'required', 'actual', 'result', 'message');
    }
}
