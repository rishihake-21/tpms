<?php

namespace App\Http\Controllers\Web;

use App\Enums\PlacementStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Experience;
use App\Models\Placement;
use App\Services\AuditLogger;
use App\Services\PlacementPolicyService;
use App\Services\PlacementService;
use App\Support\CsvSafe;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CareerController extends Controller
{
    private const DESTINATIONS = ['Campus employment', 'Off-campus employment', 'Higher education', 'Entrepreneurship', 'Government service', 'Freelancing', 'Seeking employment', 'Other'];

    public function __construct(private AuditLogger $audit) {}

    public function index(Request $request)
    {
        $personal = $request->user()->hasRole(Role::STUDENT);
        $student = $personal ? $request->user()->student()->firstOrFail() : null;
        $year = $this->year($request);
        $internships = Experience::where('type', 'INTERNSHIP')->whereIn('status', ['VERIFIED', 'SELF_DECLARED', 'PENDING'])
            ->when($personal, fn ($q) => $q->where('student_id', $student->id))
            ->when(! $personal && $year, fn ($q) => $q->whereHas('student', fn ($s) => $s->where('graduation_year', $year)))
            ->with('student:id,full_name,university_id')->latest('id')->simplePaginate(10)->withQueryString();
        $updates = DB::table('internship_updates')->whereIn('experience_id', $internships->pluck('id'))->orderByDesc('id')->get()->groupBy('experience_id');
        $destinations = self::DESTINATIONS;
        $offers = $personal ? Placement::where('student_id', $student->id)->with('company:id,name')->latest('id')->get() : collect();
        $outcome = $personal ? DB::table('graduate_outcomes')->where('student_id', $student->id)->first() : null;
        $counts = $personal ? collect() : $this->report($year)->selectRaw("coalesce(g.destination, 'No response') as category, count(*) as total")
            ->groupBy('g.destination')->orderBy('category')->get();

        return view('work.career', compact('personal', 'offers', 'internships', 'updates', 'destinations', 'outcome', 'counts', 'year'));
    }

    public function decide(Request $request, int $id, PlacementPolicyService $policies, PlacementService $placements)
    {
        $data = $request->validate(['decision' => 'required|in:accept,decline', 'confirm' => 'accepted', 'version' => 'required|string']);
        DB::transaction(function () use ($request, $id, $policies, $placements, $data) {
            $student = $policies->lockStudent($request->user()->student()->firstOrFail()->id);
            abort_if($student->isLocked() || ! $request->user()->hasVerifiedEmail(), 403);
            $offer = Placement::where('student_id', $student->id)->lockForUpdate()->findOrFail($id);
            abort_unless($offer->status === PlacementStatus::OFFERED && ! $offer->accepted_at && $offer->decisionVersion() === $data['version'], 409, 'This offer changed. Refresh and review the current terms.');
            if ($data['decision'] === 'decline') {
                $placements->decline($request->user(), $offer, 'Declined by student');

                return;
            }
            $offer->forceFill(['accepted_at' => now()])->save();
            $this->audit->record('offer.accepted', $offer, $student->id);
        });

        return back()->with('status', 'Your decision was recorded.');
    }

    public function outcome(Request $request)
    {
        $student = $request->user()->student()->firstOrFail();
        abort_if($student->isLocked(), 403);
        $data = $request->validate(['destination' => ['required', Rule::in(self::DESTINATIONS)], 'organization' => 'nullable|string|max:150']);
        DB::table('graduate_outcomes')->upsert([['student_id' => $student->id, 'updated_at' => now(), 'organization' => $data['organization'] ?? null, 'destination' => $data['destination']]], ['student_id']);

        return back()->with('status', 'Graduate survey saved.');
    }

    public function progress(Request $request, int $id)
    {
        $student = $request->user()->student()->firstOrFail();
        abort_if($student->isLocked(), 403);
        $experience = Experience::where('student_id', $student->id)->where('type', 'INTERNSHIP')->whereIn('status', ['VERIFIED', 'SELF_DECLARED', 'PENDING'])->findOrFail($id);
        $data = $request->validate(['progress' => 'required|string|max:2000']);
        DB::table('internship_updates')->insert(['experience_id' => $experience->id, 'created_at' => now()] + $data);

        return back()->with('status', 'Progress shared with the placement office.');
    }

    public function feedback(Request $request, int $id)
    {
        $data = $request->validate(['feedback' => 'required|string|max:1000']);
        $count = DB::table('internship_updates')->where('id', $id)->whereNull('reviewed_at')->update(['reviewed_by' => $request->user()->id, 'reviewed_at' => now()] + $data);
        abort_unless($count, 409);

        return back()->with('status', 'Review shared with the student.');
    }

    private function year(Request $request): ?int
    {
        $request->validate(['year' => 'nullable|integer|between:2000,2100']);

        return $request->integer('year') ?: null;
    }

    private function report(?int $year)
    {
        return DB::table('students as s')->leftJoin('graduate_outcomes as g', 'g.student_id', '=', 's.id')
            ->when($year, fn ($q) => $q->where('s.graduation_year', $year));
    }

    public function export(Request $request)
    {
        $rows = $this->report($this->year($request))->join('departments as d', 's.department_id', '=', 'd.id')
            ->select('s.university_id', 's.full_name', 'd.code', 's.graduation_year', 'g.destination', 'g.organization', 'g.updated_at')->orderBy('s.id');

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['University ID', 'Name', 'Department', 'Graduation year', 'Self-reported destination', 'Organization', 'Updated'], ',', '"', '');
            foreach ($rows->lazy(500) as $row) {
                fputcsv($out, CsvSafe::row(array_values((array) $row)), ',', '"', '');
            }
            fclose($out);
        }, 'graduate-outcomes.csv', ['Content-Type' => 'text/csv', 'Cache-Control' => 'private, no-store']);
    }

    public function companies(Request $request)
    {
        $request->validate(['company' => 'nullable|integer|min:1']);
        $companies = Company::orderBy('name')->get(['id', 'name']);
        $company = $request->integer('company');
        $contacts = DB::table('company_interactions as i')->join('companies as c', 'c.id', '=', 'i.company_id')->join('users as u', 'u.id', '=', 'i.owner_id')
            ->when($company, fn ($q) => $q->where('company_id', $company))->select('i.*', 'c.name as company', 'u.name as owner')
            ->orderByRaw('completed_at IS NOT NULL, follow_up ASC NULLS LAST, i.id DESC')->simplePaginate(20)->withQueryString();

        return view('work.contacts', compact('contacts', 'companies', 'company'));
    }

    public function contact(Request $request)
    {
        $data = $request->validate(['company_id' => 'required|integer|exists:companies,id', 'summary' => 'required|string|max:1200', 'follow_up' => 'nullable|date_format:Y-m-d']);
        DB::table('company_interactions')->insert(['owner_id' => $request->user()->id, 'created_at' => now()] + $data);

        return redirect()->route('tpo.contacts', ['company' => $data['company_id']])->with('status', 'Interaction recorded.');
    }

    public function complete(Request $request,int $id)
    {
        $count = DB::table('company_interactions')->where('id',$id)->where('owner_id',$request->user()->id)->whereNull('completed_at')->update(['completed_at' => now()]);
        abort_unless($count,404);

        return back()->with('status','Follow-up completed.');
    }
}
