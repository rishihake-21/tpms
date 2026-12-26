<?php

namespace App\Http\Controllers\Web;

use App\Enums\ApplicationStage;
use App\Enums\DriveStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\InterviewScheduleRequest;
use App\Models\Application;
use App\Models\Company;
use App\Models\Department;
use App\Models\Interview;
use App\Models\PlacementDrive;
use App\Models\PlacementPolicy;
use App\Services\UniversityStatsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Renders TPO pages and their initial form options. Page scripts use the JSON API for updates.
 */
class TpoPageController extends Controller
{
    private const STAGES = [
        'APPLIED' => 'Applied', 'SHORTLISTED' => 'Shortlisted', 'APTITUDE' => 'Aptitude', 'TECHNICAL' => 'Technical', 'HR' => 'HR',
        'SELECTED' => 'Selected', 'OFFER_RECEIVED' => 'Offer received', 'PLACED' => 'Placed', 'REJECTED' => 'Rejected', 'WITHDRAWN' => 'Withdrawn',
    ];

    public function dashboard(Request $request, UniversityStatsService $stats)
    {
        $request->validate(['graduation_year' => ['nullable', 'integer', 'between:2000,2100']]);
        $year = $request->filled('graduation_year') ? $request->integer('graduation_year') : null;

        return view('tpo.dashboard', [
            'years' => $this->years(),
            'graduationYear' => $year,
            'stats' => $stats->dashboard($year),
            'departments' => $stats->summaryBy('department', $year),
            'companies' => array_slice($stats->companySummary($year), 0, 8),
        ]);
    }

    public function companies()
    {
        return view('tpo.companies.index');
    }

    public function drives()
    {
        return view('tpo.drives.index', ['companies' => $this->companyOptions(), 'years' => $this->years()]);
    }

    public function createDrive()
    {
        return view('tpo.drives.form', [
            'driveId' => null,
            'companies' => $this->companyOptions(true),
            'departments' => Department::query()->where('is_active', true)->with('program')->orderBy('program_id')->orderBy('name')->get(),
            'years' => $this->futureYears(),
        ]);
    }

    public function editDrive(int $id)
    {
        PlacementDrive::query()->findOrFail($id);

        return view('tpo.drives.form', [
            'driveId' => $id,
            'companies' => $this->companyOptions(false),   // an existing drive may point at a company that was deactivated later
            'departments' => Department::query()->with('program')->orderBy('program_id')->orderBy('name')->get(),
            'years' => $this->futureYears(PlacementDrive::query()->whereKey($id)->value('graduation_year')),
        ]);
    }

    public function showDrive(int $id)
    {
        PlacementDrive::query()->findOrFail($id);

        return view('tpo.drives.show', ['driveId' => $id]);
    }

    public function interviews(int $id)
    {
        $drive = PlacementDrive::query()->with('company')->findOrFail($id);
        abort_unless(in_array($drive->status, [DriveStatus::PUBLISHED, DriveStatus::CLOSED], true), 404);

        return view('tpo.drives.interviews', [
            'drive' => $drive,
            'candidates' => $drive->applications()->whereIn('stage', ApplicationStage::recruitmentValues())
                ->with('student:id,full_name,university_id')->orderBy('id')->get(['id', 'student_id', 'stage']),
            'rounds' => Interview::ROUNDS,
            'maxCandidates' => InterviewScheduleRequest::MAX_CANDIDATES,
            'timezone' => config('tpms.timezone'),
        ]);
    }

    public function applications()
    {
        return view('tpo.applications.index', [
            'companies' => $this->companyOptions(),
            'departments' => Department::query()->with('program:id,name,code')->orderBy('program_id')->orderBy('name')->get(['id', 'name', 'code', 'program_id']),
            'stages' => self::STAGES,
            'years' => $this->years(),
        ]);
    }

    public function showApplication(int $id)
    {
        Application::query()->findOrFail($id);

        return view('tpo.applications.show', ['applicationId' => $id]);
    }

    public function placementPolicy()
    {
        $policy = PlacementPolicy::current();

        return view('tpo.placements.policy', [
            'policy' => $policy,
            'companies' => Company::query()->where('is_active', true)->orWhereIn('id', $policy->dream_company_ids)
                ->orderBy('name')->get(['id', 'name', 'is_active']),
            'modes' => PlacementPolicy::MODES,
        ]);
    }

    public function placements()
    {
        return view('tpo.placements.index', [
            'companies' => $this->companyOptions(),
            'departments' => Department::query()->with('program:id,name,code')->orderBy('program_id')->orderBy('name')->get(['id', 'name', 'code', 'program_id']),
            'years' => $this->years(),
        ]);
    }

    public function reports()
    {
        return view('tpo.reports.index', [
            'years' => $this->years(),
            'departments' => Department::query()->with('program:id,name,code')->orderBy('program_id')->orderBy('name')->get(['id', 'name', 'code', 'program_id']),
        ]);
    }

    // ---------------------------------------------------------------------------------------------

    private function companyOptions(bool $activeOnly = false)
    {
        return Company::query()->when($activeOnly, fn ($q) => $q->where('is_active', true))->orderBy('name')->get(['id', 'name']);
    }

    /** Distinct graduation years of registered students. */
    private function studentYears(): array
    {
        return DB::table('students')->distinct()->pluck('graduation_year')->map(fn ($y) => (int) $y)->all();
    }

    /** Batches that exist in the data, newest first, plus the current and next batch so a fresh install has options. */
    private function years(): array
    {
        $now = (int) date('Y');

        return collect($this->studentYears())->merge([$now, $now + 1, $now + 2, $now + 3])->unique()->sortDesc()->values()->all();
    }

    /** Batches a new drive can target: this year to six years ahead (matches the API rule). */
    private function futureYears(?int $include = null): array
    {
        $now = (int) date('Y');
        $years = range($now - 1, $now + 6);
        if ($include !== null && ! in_array($include, $years, true)) {
            $years[] = $include;
        }
        sort($years);

        return $years;
    }
}
