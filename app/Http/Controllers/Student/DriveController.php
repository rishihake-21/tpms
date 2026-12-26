<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\PlacementDrive;
use App\Services\ApplicationService;
use App\Services\Student\StudentDriveService;
use App\Support\DrivePresenter;
use App\Support\DriveReadiness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What a student sees of placement drives.
 * Default list = drives they are ELIGIBLE for; ?scope=all also shows the ones they are not (with the reasons).
 */
class DriveController extends Controller
{
    public function __construct(private StudentDriveService $drives) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate(['scope' => ['sometimes', 'in:eligible,all']]);
        $items = $this->drives->publishedFor($this->currentStudent($request), openOnly: true);

        if (($filters['scope'] ?? 'eligible') === 'eligible') {
            $items = $items->filter(fn (DriveReadiness $item) => $item->eligibility->isEligible() || $item->application !== null);
        }

        $data = $items->values()->map(function (DriveReadiness $item) {
            return DrivePresenter::summary($item->drive) + $item->toArray() + [
                'eligibility' => ['status' => $item->eligibility->status, 'reasons' => $item->eligibility->reasons()],
                'my_application_stage' => $item->application?->stage->value,
            ];
        });

        return response()->json(['data' => $data]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $item = $this->drives->findFor($this->currentStudent($request), $id);
        $mine = $item->application;
        $detail = DrivePresenter::detail($item->drive);

        return response()->json(['data' => array_merge($detail, $item->toArray(), [
            'criteria' => $detail['eligibility'],
            'eligibility' => $item->eligibility->toArray(),
            'my_application' => $mine ? ['id' => $mine->id, 'stage' => $mine->stage->value, 'applied_at' => $mine->applied_at] : null,
        ])]);
    }

    public function apply(Request $request, int $id, ApplicationService $applications): JsonResponse
    {
        $student = $this->currentStudent($request);
        $drive = PlacementDrive::query()->findOrFail($id);

        $application = $applications->apply($student, $drive, $request->user(), (array) $request->post('declarations'));

        return response()->json(['data' => [
            'id' => $application->id,
            'drive' => ['id' => $drive->id, 'title' => $drive->title, 'company' => $application->drive->company->name],
            'stage' => $application->stage->value,
            'applied_at' => $application->applied_at,
        ]], 201);
    }
}
