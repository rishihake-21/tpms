<?php

namespace App\Http\Controllers\Tpo;

use App\Http\Controllers\Controller;
use App\Http\Requests\InterviewScheduleRequest;
use App\Models\Interview;
use App\Models\PlacementDrive;
use App\Services\InterviewService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InterviewController extends Controller
{
    public function __construct(private InterviewService $service) {}

    public function index(int $driveId): JsonResponse
    {
        PlacementDrive::query()->findOrFail($driveId);
        $slots = Interview::query()->forDrive($driveId)->upcoming()->with('student:id,full_name,university_id')
            ->orderBy('starts_at')->orderBy('id')->get();

        return response()->json(['data' => $slots->map($this->row(...))]);
    }

    public function preview(InterviewScheduleRequest $request, int $driveId): JsonResponse
    {
        $slots = $this->service->schedule($request->user(), $driveId, $request->validated(), preview: true);

        return response()->json(['data' => $slots->map($this->row(...))]);
    }

    public function store(InterviewScheduleRequest $request, int $driveId): JsonResponse
    {
        $slots = $this->service->schedule($request->user(), $driveId, $request->validated());

        return response()->json(['data' => $slots->map($this->row(...))], 201);
    }

    public function update(InterviewScheduleRequest $request, int $id): JsonResponse
    {
        $interview = Interview::query()->with('application:id,drive_id')->findOrFail($id);
        $slots = $this->service->schedule($request->user(), $interview->application->drive_id,
            $request->validated(), existing: $interview);

        return response()->json(['data' => $this->row($slots->first())]);
    }

    public function cancel(Request $request, int $id): JsonResponse
    {
        $data = $request->validate([
            'version' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'max:500'],
        ]);
        $this->service->cancel($request->user(), $id, (int) $data['version'], $data['reason']);

        return response()->json(['cancelled' => true]);
    }

    private function row(Interview $slot): array
    {
        return $slot->summary() + [
            'student' => $slot->student->only(['full_name', 'university_id']),
            'version' => $slot->version,
            'local_start' => $slot->starts_at->setTimezone(config('tpms.timezone'))->format('Y-m-d\\TH:i'),
            'duration_minutes' => (int) $slot->starts_at->diffInMinutes($slot->ends_at),
            'can_change' => $slot->starts_at->gt(now()),
        ];
    }
}
