<?php

namespace App\Http\Controllers\Web;

use App\Enums\ApplicationStage;
use App\Http\Controllers\Controller;
use App\Services\Recruiter\ApplicantService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RecruiterPageController extends Controller
{
    public function __invoke(Request $request, ApplicantService $applicants): View
    {
        $recruiter = $request->attributes->get('recruiter');
        $drives = $applicants->drives($recruiter);
        $request->validate(['drive_id' => ['nullable', 'integer', 'min:1']]);
        $driveId = $request->filled('drive_id') ? $request->integer('drive_id') : null;
        $selectedDrive = collect($drives)->firstWhere('id', $driveId);
        abort_if($driveId && ! $selectedDrive, 404);

        $stages = [];
        foreach ($selectedDrive ? [$selectedDrive] : $drives as $drive) {
            foreach ($drive['stages'] as $stage => $count) {
                $stages[$stage] = ($stages[$stage] ?? 0) + $count;
            }
        }

        $recent = collect($stages ? $applicants->recentByStage($recruiter, $driveId) : []);
        $columns = [];
        foreach ([
            'Applied' => ['APPLIED'],
            'Shortlisted' => ['SHORTLISTED'],
            'Assessments' => ['APTITUDE', 'TECHNICAL', 'HR'],
            'Selected & hired' => ApplicationStage::selectedValues(),
        ] as $label => $codes) {
            $counts = array_intersect_key($stages, array_flip($codes));
            $columns[] = [
                'label' => $label,
                'count' => array_sum($counts),
                'stages' => $counts,
                'cards' => $recent->whereIn('stage', $codes)->sortByDesc('updated')->take(3),
            ];
        }

        return view('recruiter.dashboard', [
            'selectedDrive' => $selectedDrive,
            'columns' => $columns,
            'recruiter' => $recruiter,
            'company' => $recruiter->company,
            'drives' => $drives,
            'applications' => [
                'by_stage' => $stages,
                'total' => array_sum($stages),
                'in_recruitment' => array_sum(array_intersect_key($stages, array_flip(ApplicationStage::recruitmentValues()))),
                'selected' => array_sum(array_intersect_key($stages, array_flip(ApplicationStage::selectedValues()))),
            ],
        ]);
    }
}
