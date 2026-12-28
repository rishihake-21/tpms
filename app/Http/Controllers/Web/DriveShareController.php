<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Mail\DriveAccess;
use App\Models\AuditLog;
use App\Models\DriveShare;
use App\Models\PlacementDrive;
use App\Services\AuditLogger;
use App\Services\DriveShareMail;
use App\Services\SharedApplicants;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DriveShareController extends Controller
{
    public function __construct(private SharedApplicants $applicants, private AuditLogger $audit)
    {
    }

    private function active(int $id): PlacementDrive
    {
        return PlacementDrive::with('company')->whereIn('status', ['PUBLISHED','CLOSED'])
            ->whereHas('company', fn ($q) => $q->where('is_active', true))->findOrFail($id);
    }

    public function index(int $drive)
    {
        $drive = PlacementDrive::with('company')->findOrFail($drive);
        $shares = DriveShare::where('drive_id', $drive->id)->latest('id')->simplePaginate(10, ['*'], 'links')->withQueryString();
        $events = AuditLog::where('subject_type', 'DriveShare')
            ->whereIn('subject_id', DriveShare::where('drive_id', $drive->id)->select('id'))
            ->latest('id')->simplePaginate(15, ['*'], 'events')->withQueryString();
        // Only applications made under the older consent still need a contact-free check.
        $files = $this->applicants->resumes($drive)->where('a.stage','APPLIED')
            ->whereRaw("coalesce((a.data_snapshot->'consent'->>'version')::int, 0) < ?", [SharedApplicants::FULL_RESUME_CONSENT])
            ->join('students as s', 's.id', '=', 'a.student_id')->addSelect('s.full_name')
            ->orderBy('a.id')->simplePaginate(20, ['*'], 'files')->withQueryString();
        $count = $this->applicants->eligible($drive)->count();

        return response()->view('shares.manage', compact('drive','shares','events','files','count'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function send(Request $request, int $drive, DriveShareMail $mail)
    {
        $drive = $this->active($drive);
        $data = $request->validate(['recipient'=>'required|email:rfc|max:254', 'include_resumes'=>'sometimes|boolean']);
        $root = rtrim(config('app.url'), '/');
        if (app()->environment('production') && ! str_starts_with($root,'https://')) {
            return back()->withErrors(['recipient'=>'Configure an HTTPS application URL before sharing.']);
        }

        $token = bin2hex(random_bytes(32));
        $share = DB::transaction(function () use ($request, $drive, $data, $token) {
            $share = DriveShare::create([
                'reference'=>Str::uuid()->toString(), 'token_hash'=>hash('sha256', $token),
                'drive_id'=>$drive->id, 'company_id'=>$drive->company_id, 'created_by'=>$request->user()->id,
                'recipient'=>$data['recipient'], 'include_resumes'=>$request->boolean('include_resumes'),
                'expires_at'=>now()->addDays(14),
            ]);
            $this->audit->record('share.created', $share, null, meta: [
                'recipient'=>$share->recipient,'drive_id'=>$drive->id,'include_resumes'=>$share->include_resumes,
            ]);

            return $share;
        });

        // Use the configured origin rather than the incoming Host header.
        $link = $root.route('share.open', ['token'=>$token], false);
        if (! $mail->deliver($share->recipient, new DriveAccess(link: $link))) {
            $share->update(['revoked_at'=>now()]);
            $this->audit->record('share.delivery_failed', $share, null, meta: ['recipient'=>$share->recipient]);

            return back()->withErrors(['recipient'=>'Could not send the invitation. The link is disabled. Check the mail configuration.']);
        }

        return back()->with('status','Invitation emailed to '.$share->recipient.'.');
    }

    public function revoke(int $drive, int $share)
    {
        DB::transaction(function () use ($drive, $share) {
            $link = DriveShare::where('drive_id', $drive)->lockForUpdate()->findOrFail($share);
            if (! $link->revoked_at) {
                $link->update(['revoked_at'=>now(),'code_hash'=>null]);
                $this->audit->record('share.revoked', $link, null, meta: ['recipient'=>$link->recipient]);
            }
        });

        return back()->with('status','Link disabled for all browsers.');
    }

    public function review(Request $request, int $drive, int $application, string $uuid)
    {
        $drive = $this->active($drive);
        $request->validate(['action'=>'required|in:clear,remove','checked'=>'required_if:action,clear|in:1']);
        DB::transaction(function () use ($request, $drive, $application, $uuid) {
            $app = $this->applicants->eligible($drive)->where('stage','APPLIED')->lockForUpdate()->findOrFail($application);
            $file = $this->applicants->resumes($drive)->where('a.id',$app->id)->where('documents.uuid',$uuid)->firstOrFail();
            $keys = ['application_id'=>$app->id,'document_id'=>$file->id];
            if ($request->input('action') === 'clear') {
                DB::table('drive_resume_reviews')->upsert([$keys+['reviewed_by'=>$request->user()->id,'reviewed_at'=>now()]], array_keys($keys));
            } else {
                DB::table('drive_resume_reviews')->where($keys)->delete();
            }
            $this->audit->record('resume.early_'.$request->input('action'), $app, $app->student_id, meta: $keys);
        });

        return back()->with('status','Early résumé access updated.');
    }
}
