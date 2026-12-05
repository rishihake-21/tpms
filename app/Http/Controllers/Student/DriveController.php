<?php

namespace App\Http\Controllers\Student;

use App\Enums\DriveStatus;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\PlacementDrive;
use App\Models\Student;
use App\Services\ApplicationService;
use App\Services\EligibilityEngine;
use App\Services\ProfileCompletenessService;
use App\Services\VerifiedAcademicProfileService;
use App\Support\DrivePresenter;
use App\Support\EligibilityResult;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What a student sees of placement drives.
 * Default list = drives they are ELIGIBLE for; ?scope=all also shows the ones they are not (with the reasons).
 */
class DriveController extends Controller
{
    public function __construct(
        private EligibilityEngine $engine,
        private VerifiedAcademicProfileService $academics,
    ) {
    }

    public function index(Request $request, ProfileCompletenessService $completeness): JsonResponse
    {
        $request->validate(['scope' => ['sometimes', 'in:eligible,all']]);
        $student = $this->currentStudent($request);
        $scope = $request->string('scope', 'eligible')->toString();

        $drives = $this->targetedDrives($student)
            ->where('status', DriveStatus::PUBLISHED->value)->where('application_deadline', '>', now())
            ->with(['company:id,name', 'eligibility', 'branches', 'departments.program'])->orderBy('application_deadline')->get();

        $applied = Application::query()->where('student_id', $student->id)->pluck('stage', 'drive_id');
        $liveRecords = $drives->isNotEmpty() ? $student->academicRecords()->live()->get() : collect();
        $snapshot = $drives->isNotEmpty() ? $this->academics->fromRecords($student, $liveRecords) : null;
        $profileReady = $drives->isNotEmpty() ? $completeness->summarize($student, $liveRecords)['can_apply'] : false;

        $items = $drives->map(function (PlacementDrive $drive) use ($student, $applied, $profileReady, $snapshot) {
            $result = $this->engine->evaluateWithSnapshot($student, $drive, $snapshot);
            $mine = $applied[$drive->id] ?? null;

            return DrivePresenter::summary($drive) + [
                'eligibility' => ['status' => $result->status, 'reasons' => $result->reasons()],
                'my_application_stage' => $mine?->value,
                'can_apply' => $mine === null && $result->isEligible() && $profileReady,
            ];
        });

        if ($scope === 'eligible') {
            $items = $items->filter(fn ($i) => $i['eligibility']['status'] === EligibilityResult::ELIGIBLE || $i['my_application_stage'] !== null);
        }

        return response()->json(['data' => $items->values()]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $student = $this->currentStudent($request);

        $drive = PlacementDrive::query()->whereIn('status', [DriveStatus::PUBLISHED->value, DriveStatus::CLOSED->value])
            ->where(fn (Builder $q) => $q
                ->where(fn (Builder $t) => $this->scopeTargeted($t, $student))
                ->orWhereHas('applications', fn (Builder $a) => $a->where('student_id', $student->id)))
            ->with(['company', 'eligibility', 'branches', 'departments.program'])
            ->findOrFail($id);

        $result = $this->engine->evaluate($student, $drive);
        $mine = Application::query()->where('drive_id', $drive->id)->where('student_id', $student->id)->first();

        // array_merge, not `+`: detail() already has an `eligibility` key (the drive's criteria), and `+` would keep it
        // and silently drop this student's result. The criteria stay available under `criteria`.
        $detail = DrivePresenter::detail($drive);

        return response()->json(['data' => array_merge($detail, [
            'criteria' => $detail['eligibility'],
            'eligibility' => $result->toArray(),   // full per-criterion breakdown
            'my_application' => $mine ? ['id' => $mine->id, 'stage' => $mine->stage->value, 'applied_at' => $mine->applied_at] : null,
        ])]);
    }

    public function apply(Request $request, int $id, ApplicationService $applications): JsonResponse
    {
        $student = $this->currentStudent($request);
        $drive = PlacementDrive::query()->findOrFail($id);

        $application = $applications->apply($student, $drive, $request->user());

        return response()->json(['data' => [
            'id' => $application->id,
            'drive' => ['id' => $drive->id, 'title' => $drive->title, 'company' => $application->drive->company->name],
            'stage' => $application->stage->value,
            'applied_at' => $application->applied_at,
        ]], 201);
    }

    private function targetedDrives(Student $student): Builder
    {
        return PlacementDrive::query()->where(fn (Builder $q) => $this->scopeTargeted($q, $student));
    }

    /** Same graduation year and a target department that includes every one of its divisions. */
    private function scopeTargeted(Builder $query, Student $student): Builder
    {
        return $query->where('graduation_year', $student->graduation_year)
            ->where(function (Builder $target) use ($student) {
                $target->whereHas('departments', fn (Builder $d) => $d->where('departments.id', $student->department_id))
                    ->orWhere(function (Builder $legacy) use ($student) {
                        $legacy->whereDoesntHave('departments')
                            ->whereHas('branches', function (Builder $branch) use ($student) {
                                $branch->where('branches.department_id', $student->department_id);
                            });
                    });
            });
    }
}
