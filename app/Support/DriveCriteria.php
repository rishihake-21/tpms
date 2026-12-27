<?php

namespace App\Support;

use App\Models\PlacementDrive;

/** Values shared by every check for a drive in this batch. No cross-request cache. */
final readonly class DriveCriteria
{
    public array $departmentIds;
    public int $graduation_year;
    public bool $allow_placed_students;
    public int $company_id;
    public ?string $ctc_lpa;
    public ?object $eligibility;

    public function __construct(PlacementDrive $drive)
    {
        $this->departmentIds = $drive->targetDepartmentIds();
        $this->graduation_year = $drive->graduation_year;
        $this->allow_placed_students = (bool) $drive->allow_placed_students;
        $this->company_id = $drive->company_id;
        $this->ctc_lpa = $drive->ctc_lpa;
        $this->eligibility = $drive->eligibility ? (object) $drive->eligibility->only([
            'min_cgpa', 'min_tenth_percentage', 'min_twelfth_percentage',
            'min_diploma_percentage', 'max_active_backlogs', 'max_total_backlogs',
            'diploma_counts_as_twelfth',
        ]) : null;
    }
}
