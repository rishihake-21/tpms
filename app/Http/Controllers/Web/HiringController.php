<?php

namespace App\Http\Controllers\Web;

use App\Enums\ApplicationStage;
use App\Http\Controllers\Controller;
use App\Http\Requests\DriveRules;
use App\Models\Application;
use App\Models\JobProposal;
use App\Models\PlacementDrive;
use App\Services\ApplicationService;
use App\Services\AuditLogger;
use App\Services\DriveService;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class HiringController extends Controller
{
    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request)
    {
        $recruiter = $request->attributes->get('recruiter');
        $request->validate(['drive' => ['nullable', 'integer', 'min:1']]);
        $proposals = JobProposal::with('company')
            ->when($recruiter, fn ($q) => $q->where('company_id', $recruiter->company_id))
            ->orderByRaw("(status='Pending') desc")->latest('id')->simplePaginate(8, ['*'], 'jobs')->withQueryString();
        $drives = PlacementDrive::with('company')->whereIn('status', ['PUBLISHED', 'CLOSED'])
            ->when($recruiter, fn ($q) => $q->where('company_id', $recruiter->company_id))
            ->latest('id')->get();
        $drive = $request->filled('drive') ? $drives->firstWhere('id', $request->integer('drive')) : $drives->first();
        abort_if($request->filled('drive') && ! $drive, 404);
        $candidates = $rounds = $scores = collect();
        // 4. Recommendations waiting on any drive, not only the one on screen.
        $waiting = $recruiter ? collect() : Application::query()
            ->join('placement_drives as d', 'd.id', '=', 'applications.drive_id')
            ->join('companies as c', 'c.id', '=', 'd.company_id')
            ->whereNotNull('applications.recommended_by')->where('applications.stage', 'APPLIED')
            ->whereIn('d.status', ['PUBLISHED', 'CLOSED'])
            ->groupBy('d.id', 'd.title', 'c.name')->orderBy('d.id')
            ->toBase()->get(['d.id', 'd.title', 'c.name as company', DB::raw('count(*) as total')]);
        if ($drive) {
            $candidates = Application::with('student:id,full_name,department_id', 'student.department:id,code')
                ->where('drive_id', $drive->id)
                ->when($recruiter, fn ($q) => $q->visibleToRecruiter($recruiter))
                ->where(fn ($q) => $q->whereIn('stage', ['APPLIED', ...ApplicationStage::recruitmentValues()])
                    // Round results stay on screen for the TPO after selection or rejection.
                    ->when(! $recruiter, fn ($q) => $q->orWhereExists(fn ($r) => $r->from('round_results')
                        ->whereColumn('round_results.application_id', 'applications.id'))))
                ->orderByRaw('(recommended_by is not null) desc')->orderBy('id')
                ->simplePaginate(20, ['*'], 'people')->withQueryString();
            $rounds = DB::table('hiring_rounds')->where('drive_id', $drive->id)->orderBy('position')->get();
            if (! $recruiter) {
                $scores = DB::table('round_results')->whereIn('round_id', $rounds->pluck('id'))
                    ->whereIn('application_id', $candidates->pluck('id'))->get()->groupBy('application_id');
            }
        }

        return view('work.hiring', compact('proposals', 'recruiter', 'drives', 'drive', 'candidates', 'rounds', 'scores', 'waiting'));
    }

    public function submit(Request $request)
    {
        $company = $request->attributes->get('recruiter')->company_id;
        $rules = Arr::only(DriveRules::rules(false), ['title', 'description', 'employment_type', 'ctc_lpa', 'location', 'graduation_year', 'application_deadline']);
        foreach (['description', 'employment_type'] as $field) {
            $rules[$field] = ['required', ...array_diff($rules[$field], ['sometimes', 'nullable'])];
        }
        $rules['application_deadline'] = ['required', 'date_format:Y-m-d\\TH:i'];
        $data = $request->validate($rules);
        // Same convention as the TPO drive form: campus wall-clock time in, UTC stored.
        $data['application_deadline'] = Carbon::createFromFormat('Y-m-d\\TH:i', $data['application_deadline'], config('tpms.timezone'))->utc()->toIso8601String();
        validator($data, ['application_deadline' => 'after:now'])->validate();
        DB::transaction(function () use ($request, $company, $data) {
            $job = JobProposal::create(['company_id' => $company, 'submitted_by' => $request->user()->id, 'details' => $data]);
            $this->audit->record('proposal.submitted', $job, null);
        });

        return back()->with('status', 'Submitted for placement office review.');
    }

    public function review(Request $request, JobProposal $proposal, DriveService $service)
    {
        $data = $request->validate(['decision' => 'required|in:Approved,Returned', 'feedback' => 'required_if:decision,Returned|nullable|string|max:1000']);

        return DB::transaction(function () use ($request, $data, $proposal, $service) {
            $job = JobProposal::lockForUpdate()->findOrFail($proposal->id);
            abort_unless($job->status === 'Pending', 409);
            if ($data['decision'] === 'Approved') {
                $details = ['company_id' => $job->company_id] + $job->details;
                validator($details, DriveRules::rules(false))->validate();
                $job->drive_id = $service->create($request->user(), $details)->id;
            }
            $job->status = $data['decision'];
            $job->feedback = $data['feedback'] ?? null;
            $job->reviewed_by = $request->user()->id;
            $job->save();
            $this->audit->record('proposal.reviewed', $job, null, null, ['status' => $job->status, 'drive_id' => $job->drive_id]);

            return $job->drive_id ? redirect()->route('tpo.drives.edit', $job->drive_id)->with('status', 'Draft created. Set eligibility and departments before publication.') : back()->with('status', 'Returned to recruiter.');
        });
    }

    // Only TPO approval can unlock private documents. A recommendation alone never changes stage.
    public function recommend(Request $request, int $id)
    {
        DB::transaction(function () use ($request, $id) {
            $app = Application::visibleToRecruiter($request->attributes->get('recruiter'))->lockForUpdate()->findOrFail($id);
            abort_unless($app->stage === ApplicationStage::APPLIED && ! $app->recommended_by, 409);
            $app->forceFill(['recommended_by' => $request->user()->id])->save();
            $this->audit->record('shortlist.requested', $app, $app->student_id);
        });

        return back()->with('status', 'Recommendation sent to the placement office.');
    }

    public function decide(Request $request, int $id, ApplicationService $service)
    {
        $data = $request->validate(['decision' => 'required|in:approve,dismiss']);
        DB::transaction(function () use ($request, $id, $service, $data) {
            $app = Application::lockForUpdate()->findOrFail($id);
            abort_unless($app->recommended_by && $app->stage === ApplicationStage::APPLIED, 409);
            $app->forceFill(['recommended_by' => null])->save();
            if ($data['decision'] === 'approve') {
                $service->changeStage($request->user(), $app, ApplicationStage::SHORTLISTED, 'Recruiter recommendation approved');
            } else {
                $this->audit->record('shortlist.dismissed', $app, $app->student_id);
            }
        });

        return back()->with('status', 'Recommendation reviewed.');
    }

    public function round(Request $request, PlacementDrive $drive)
    {
        $title = $request->validate(['title' => 'required|string|max:100'])['title'];
        DB::transaction(function () use ($drive, $title) {
            $drive = PlacementDrive::whereIn('status', ['PUBLISHED', 'CLOSED'])->lockForUpdate()->findOrFail($drive->id);
            $rounds = DB::table('hiring_rounds')->where('drive_id', $drive->id);
            abort_if((clone $rounds)->where('title', $title)->exists(), 409, 'Round already exists.');
            $rounds->insert(['drive_id' => $drive->id, 'title' => $title, 'position' => $rounds->count() + 1]);
            $this->audit->record('round.added', $drive, null, null, ['title' => $title]);
        });

        return back()->with('status', 'Round added.');
    }

    public function score(Request $request, int $round, int $id)
    {
        $data = $request->validate(['score' => 'required|integer|between:0,100', 'verdict' => 'required|in:Pass,Hold,Fail', 'notes' => 'nullable|string|max:1000']);
        DB::transaction(function () use ($request, $round, $id, $data) {
            $step = DB::table('hiring_rounds')->find($round);
            abort_unless($step, 404);
            $app = Application::where('drive_id', $step->drive_id)->whereIn('stage', ApplicationStage::recruitmentValues())
                ->whereHas('drive', fn ($d) => $d->whereIn('status', ['PUBLISHED', 'CLOSED']))->lockForUpdate()->findOrFail($id);
            $keys = ['application_id' => $id, 'round_id' => $round];
            DB::table('round_results')->updateOrInsert($keys,$data + ['updated_at' => now(), 'evaluator_id' => $request->user()->id]);
            $this->audit->record('round.evaluated',$app,$app->student_id,null,$keys + Arr::only($data,['score', 'verdict']));
        });

        return back()->with('status','Evaluation saved. Official stages are managed in Applications.');
    }
}
