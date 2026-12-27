<?php

namespace App\Models;

use App\Enums\AcademicLevel;
use App\Enums\AdmissionType;
use App\Models\Application;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Student extends Model
{
    /** Identity/admission columns are system-controlled: never mass-assigned from a request. */
    protected $guarded = ['id', 'user_id', 'master_list_id', 'university_id', 'department_id', 'branch_id', 'division_id',
        'admission_type', 'admission_year', 'graduation_year', 'current_semester', 'profile_locked_at'];

    protected function casts(): array
    {
        return [
            'admission_type' => AdmissionType::class,
            'date_of_birth' => 'date',
            'identity_confirmed_at' => 'datetime',
            'profile_locked_at' => 'datetime',
            'skills' => 'array',
            'languages' => 'array',
            'preferred_roles' => 'array',
            'preferred_locations' => 'array',
            'opted_out_of_placement' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function division(): BelongsTo
    {
        return $this->belongsTo(Division::class);
    }

    public function academicRecords(): HasMany
    {
        return $this->hasMany(AcademicRecord::class);
    }

    public function experiences(): HasMany
    {
        return $this->hasMany(Experience::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function upcomingInterviews(): HasMany
    {
        return $this->hasMany(Interview::class)->upcoming()->with('application.drive.company')->orderBy('starts_at');
    }

    /** @return list<int> */
    public function savedDriveIds(): array
    {
        return $this->getConnection()->table('saved_drives')->where('student_id', $this->id)->pluck('drive_id')->all();
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    public function scopeAvailableForPlacement(Builder $query): Builder
    {
        return $query->whereNull('profile_locked_at')->where('opted_out_of_placement', false)
            ->whereHas('user', fn ($q) => $q->where('is_active', true));
    }

    public function scopeInDepartment(Builder $query, int $departmentId): Builder
    {
        return $query->where('department_id', $departmentId);
    }

    public function isLocked(): bool
    {
        return $this->profile_locked_at !== null;
    }

    public function isLateral(): bool
    {
        return $this->admission_type === AdmissionType::LATERAL;
    }

    /**
     * Whether the configured post-rollover result grace window is currently active.
     * During this window, students are not blocked from applying while last semester's
     * official results are still pending publication.
     */
    public static function inResultGracePeriod(): bool
    {
        $until = config('tpms.result_grace_until');
        if ($until === null || (is_string($until) && trim($until) === '')) {
            return false;
        }

        $tz = (string) config('tpms.timezone', 'Asia/Kolkata');

        return now($tz)->lte(Carbon::parse(is_string($until) ? trim($until) : $until, $tz)->endOfDay());
    }

    /**
     * Academic rows that MUST be verified before the student can apply anywhere.
     *  - regular : 10th, 12th, semesters 1 .. current-1 (or current-2 during result grace period)
     *  - lateral : 10th, Diploma, semesters 3 .. current-1 (or current-2 during result grace period; 12th optional)
     * The current semester has no result yet, so it is never required.
     *
     * @return list<array{0: AcademicLevel, 1: int|null}>
     */
    public function requiredAcademicKeys(): array
    {
        $keys = [[AcademicLevel::TENTH, null]];
        $keys[] = $this->isLateral() ? [AcademicLevel::DIPLOMA, null] : [AcademicLevel::TWELFTH, null];

        $until = $this->current_semester - (self::inResultGracePeriod() ? 1 : 0);

        for ($sem = $this->admission_type->firstSemester(); $sem < $until; $sem++) {
            $keys[] = [AcademicLevel::DEGREE_SEM, $sem];
        }

        return $keys;
    }

    public function maxSemesters(): int
    {
        if (! $this->relationLoaded('department') && $this->department_id !== null) {
            $this->load('department.program');
        } elseif ($this->department !== null && ! $this->department->relationLoaded('program')) {
            $this->department->load('program');
        }

        return (int) ($this->department?->program?->total_semesters ?? Program::DEFAULT_SEMESTERS);
    }

    /** Which levels / semesters this student is allowed to create a record for. */
    public function allowsAcademicKey(AcademicLevel $level, ?int $semester): bool
    {
        return match ($level) {
            AcademicLevel::TENTH, AcademicLevel::TWELFTH => true,
            AcademicLevel::DIPLOMA => $this->isLateral(),
            AcademicLevel::DEGREE_SEM => $semester !== null
                && $semester >= $this->admission_type->firstSemester()
                && $semester <= min($this->current_semester, $this->maxSemesters()),
        };
    }
}
