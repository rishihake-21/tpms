<?php

namespace App\Services\Student;

use App\Enums\DriveStatus;
use App\Models\PlacementDrive;
use App\Models\Student;
use App\Services\EligibilityEngine;
use App\Services\ProfileCompletenessService;
use App\Services\VerifiedAcademicProfileService;
use App\Support\DriveReadiness;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Shared visibility and application checks for the student portal and the student API. */
class StudentDriveService
{
    private const RELATIONS = ['company:id,name,is_active', 'eligibility', 'branches', 'departments.program'];

    public function __construct(
        private EligibilityEngine $engine,
        private VerifiedAcademicProfileService $academics,
        private ProfileCompletenessService $completeness,
    ) {}

    /** Single visibility boundary for listings and bookmarks. */
    public function publishedQuery(Student $student): Builder
    {
        return PlacementDrive::query()
            ->where('status', DriveStatus::PUBLISHED->value)
            ->where(fn (Builder $query) => $this->targeted($query, $student));
    }

    /** @return Collection<int, DriveReadiness> */
    public function publishedFor(Student $student, bool $openOnly = false): Collection
    {
        $drives = $this->publishedQuery($student)
            ->when($openOnly, fn (Builder $query) => $query->where('application_deadline', '>', now()))
            ->with(self::RELATIONS)
            ->orderBy('application_deadline')->orderBy('id')->get();

        return $this->assess($student, $drives);
    }

    public function findFor(Student $student, int $id): DriveReadiness
    {
        // Keep historical applications accessible when a student's department or batch changes.
        $drive = PlacementDrive::query()
            ->whereIn('status', [DriveStatus::PUBLISHED->value, DriveStatus::CLOSED->value])
            ->where(fn (Builder $visible) => $visible
                ->where(fn (Builder $query) => $this->targeted($query, $student))
                ->orWhereHas('applications', fn (Builder $q) => $q->where('student_id', $student->id)))
            ->with(self::RELATIONS)
            ->findOrFail($id);

        return $this->assess($student, collect([$drive]))->first();
    }

    private function targeted(Builder $query, Student $student): Builder
    {
        return $query->where('graduation_year', $student->graduation_year)
            ->where(function (Builder $target) use ($student) {
                $target->whereHas('departments', fn (Builder $d) => $d->where('departments.id', $student->department_id))
                    ->orWhere(function (Builder $legacy) use ($student) {
                        $legacy->whereDoesntHave('departments')
                            ->whereHas('branches', fn (Builder $b) => $b->where('branches.department_id', $student->department_id));
                    });
            });
    }

    /**
     * @param  Collection<int, PlacementDrive>  $drives
     * @return Collection<int, DriveReadiness>
     */
    private function assess(Student $student, Collection $drives): Collection
    {
        if ($drives->isEmpty()) {
            return collect();
        }

        $records = $student->academicRecords()->live()->get();
        $snapshot = $this->academics->fromRecords($student, $records);
        $profile = $this->completeness->applicationRequirements($student, $records);
        $results = $this->engine->evaluateDrives($student, $drives, $snapshot);
        $applications = $student->applications()->whereIn('drive_id', $drives->pluck('id'))
            ->get(['id', 'drive_id', 'stage', 'applied_at'])->keyBy('drive_id');

        return $drives->map(fn (PlacementDrive $drive) => new DriveReadiness(
            $drive, $results[$drive->id], $applications->get($drive->id), $profile,
        ));
    }
}
