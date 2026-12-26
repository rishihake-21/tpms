<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Program;
use App\Services\SemesterProgression;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SemesterController extends Controller
{
    public function index(Request $request, int $program, SemesterProgression $progression): JsonResponse
    {
        $data = $request->validate(['department_id' => ['nullable', 'integer', 'min:1']]);

        return response()->json(['data' => $progression->preview($program, $data['department_id'] ?? null)]);
    }

    public function advance(Request $request, int $program, SemesterProgression $progression): JsonResponse
    {
        $data = $request->validate([
            'department_id' => ['nullable', 'integer', 'min:1'],
            'graduation_year' => ['required', 'integer', 'digits:4'],
            'current_semester' => ['required', 'integer', 'between:'.Program::MIN_SEMESTERS.','.Program::MAX_SEMESTERS],
            'next_semester' => ['prohibited'],
            'preview' => ['required', 'string', 'size:64'],
        ]);

        return response()->json(['data' => $progression->advance(
            $program, $data['department_id'] ?? null, $data['graduation_year'],
            $data['current_semester'], $data['preview'], $request->user()
        )]);
    }
}
