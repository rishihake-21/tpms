<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Services\Student\StudentDriveService;
use App\Support\DriveReadiness;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudentDrivePageController extends Controller
{
    public function __construct(private StudentDriveService $drives) {}

    public function index(Request $request): View
    {
        $student = $this->currentStudent($request)->load(['division', 'branch']);
        $all = $this->drives->publishedFor($student)
            ->sortBy(fn (DriveReadiness $item) => $item->status === 'UNAVAILABLE' || $item->drive->application_deadline?->isPast());
        $ready = $all->filter(fn (DriveReadiness $item) => $item->canApply());
        $readyOnly = $request->boolean('ready');

        return view('student.drives', [
            'student' => $student,
            'savedIds' => array_flip($student->savedDriveIds()),
            'drives' => $readyOnly ? $ready : $all,
            'readyOnly' => $readyOnly,
            'readyCount' => $ready->count(),
            'totalCount' => $all->count(),
        ]);
    }

    public function show(Request $request, int $drive): View
    {
        return view('student.drive-show', $this->detail($request, $drive));
    }

    public function review(Request $request, int $drive): View
    {
        return view('student.drive-apply', $this->detail($request, $drive));
    }

    private function detail(Request $request, int $drive): array
    {
        $student = $this->currentStudent($request)->load(['division', 'branch']);
        $item = $this->drives->findFor($student, $drive);

        return [
            'active' => 'student.drives',
            'student' => $student,
            'drive' => $item->drive,
            'readiness' => $item,
            'eligibility' => $item->eligibility,
            'application' => $item->application,
            'hasApplied' => $item->application !== null,
            'resume' => $item->profile['resume'],
        ];
    }
}
