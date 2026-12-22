<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Interview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InterviewController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $slots = $this->currentStudent($request)->upcomingInterviews()->get();

        return response()->json(['data' => $slots->map(fn (Interview $slot) => $slot->summary() + [
            'drive' => $slot->application->drive->only(['id', 'title']),
            'company' => $slot->application->drive->company->name,
        ])]);
    }
}
