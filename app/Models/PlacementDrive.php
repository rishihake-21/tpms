<?php

namespace App\Models;

use App\Enums\DriveStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

class PlacementDrive extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => DriveStatus::class,
            'drive_date' => 'date',
            'application_deadline' => 'datetime',
            'published_at' => 'datetime',
            'closed_at' => 'datetime',
            'allow_placed_students' => 'boolean',
            'ctc_lpa' => 'decimal:2',
            'ctc_max_lpa' => 'decimal:2',
        ];
    }

    /** A null reason means the drive itself is accepting applications. */
    public function applicationClosureReason(): ?string
    {
        return match (true) {
            $this->status !== DriveStatus::PUBLISHED => 'This drive is not accepting applications.',
            ! $this->company?->is_active => 'This company is inactive and not accepting applications.',
            $this->application_deadline === null => 'The application deadline has not been set.',
            $this->application_deadline->lte(now()) => 'The application deadline has passed.',
            default => null,
        };
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function eligibility(): HasOne
    {
        return $this->hasOne(DriveEligibility::class, 'drive_id');
    }

    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'drive_branches', 'drive_id', 'branch_id');
    }

    public function departments(): BelongsToMany
    {
        return $this->belongsToMany(Department::class, 'drive_departments', 'drive_id', 'department_id');
    }

    /**
     * Resolve department targeting for modern drives and legacy drives that were created
     * with branch_ids before the programme hierarchy existed.
     *
     * @return list<int>
     */
    public function targetDepartmentIds(): array
    {
        $this->loadMissing(['departments', 'branches']);

        // The new department pivot is authoritative for modern drives. Legacy branch-only
        // drives are resolved below for compatibility with old clients and existing tests.
        if ($this->departments->isNotEmpty()) {
            return $this->departments->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        }

        return self::resolveDepartmentIdsFromBranches($this->branches);
    }

    /**
     * Map legacy branch selections to canonical department IDs, translating the historical
     * CSE-AIML branch alias to the programme's AIML department in batched queries.
     *
     * @param  Collection<int, Branch>  $branches
     * @return list<int>
     */
    public static function resolveDepartmentIdsFromBranches(Collection $branches): array
    {
        if ($branches->isEmpty()) {
            return [];
        }

        $aimlDeptIds = $branches
            ->filter(fn (Branch $branch) => $branch->code === 'CSE-AIML')
            ->pluck('department_id')
            ->filter()
            ->unique()
            ->values();

        $aimlByProgram = [];
        $programByDept = [];
        if ($aimlDeptIds->isNotEmpty()) {
            $programByDept = Department::query()
                ->whereIn('id', $aimlDeptIds->all())
                ->pluck('program_id', 'id')
                ->all();

            $programIds = array_values(array_unique(array_filter($programByDept)));
            if ($programIds !== []) {
                $aimlByProgram = Department::query()
                    ->whereIn('program_id', $programIds)
                    ->where('code', 'AIML')
                    ->pluck('id', 'program_id')
                    ->all();
            }
        }

        return $branches->map(function (Branch $branch) use ($programByDept, $aimlByProgram) {
            if ($branch->code === 'CSE-AIML') {
                $programId = $programByDept[$branch->department_id] ?? null;

                return $programId !== null ? ($aimlByProgram[$programId] ?? null) : null;
            }

            return $branch->department_id;
        })->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class, 'drive_id');
    }

    public function scopeAcceptingApplications(Builder $query): Builder
    {
        return $query->where('status', DriveStatus::PUBLISHED)
            ->whereHas('company', fn ($q) => $q->where('is_active', true))
            ->where('application_deadline', '>', now());
    }

    public function scopeClosingWithin(Builder $query, int $hours): Builder
    {
        return $query->acceptingApplications()
            ->where('application_deadline', '<=', now()->addHours($hours))
            ->with(['company', 'eligibility', 'branches', 'departments'])
            ->orderBy('application_deadline')->orderBy('id');
    }

    /** Drives a coordinator may see: already published (or closed) AND targeting their department. */
    public function scopeVisibleToDepartment(Builder $query, int $departmentId): Builder
    {
        return $query
            ->whereIn('status', [DriveStatus::PUBLISHED->value, DriveStatus::CLOSED->value])
            ->where(function (Builder $target) use ($departmentId) {
                $target->whereHas('departments', fn (Builder $d) => $d->where('departments.id', $departmentId))
                    ->orWhere(function (Builder $legacy) use ($departmentId) {
                        $legacy->whereDoesntHave('departments')
                            ->whereHas('branches', function (Builder $branch) use ($departmentId) {
                                $branch->where('branches.department_id', $departmentId);
                            });
                    });
            });
    }

    /** Drives a student may inspect: published/closed for their batch & department, or any drive they already applied to. */
    public function scopeVisibleToStudent(Builder $query, Student $student): Builder
    {
        return $query
            ->whereIn('status', [DriveStatus::PUBLISHED->value, DriveStatus::CLOSED->value])
            ->where(function (Builder $visible) use ($student) {
                $visible->where(function (Builder $target) use ($student) {
                    $target->where('graduation_year', $student->graduation_year)
                        ->where(function (Builder $scope) use ($student) {
                            $scope->whereHas('departments', fn (Builder $d) => $d->where('departments.id', $student->department_id))
                                ->orWhere(function (Builder $legacy) use ($student) {
                                    $legacy->whereDoesntHave('departments')
                                        ->whereHas('branches', function (Builder $branch) use ($student) {
                                            $branch->where('branches.department_id', $student->department_id);
                                        });
                                });
                        });
                })->orWhereHas('applications', fn (Builder $a) => $a->where('student_id', $student->id));
            });
    }
}
