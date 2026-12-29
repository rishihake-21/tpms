<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Mail\DriveAccess;
use App\Models\DriveShare;
use App\Services\DriveShareMail;
use App\Services\SharedApplicants;
use App\Services\ResumeDownload;
use App\Support\CsvSafe;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use ZipArchive;

class CompanyAccessController extends Controller
{
    public function open(Request $request, string $token)
    {
        $share = DriveShare::available()->where('token_hash', hash('sha256', $token))->firstOrFail();
        $request->session()->put('drive_invite.'.$share->reference, $share->token_hash);

        return redirect()->route('share.gate', $share->reference);
    }

    private function lookup(Request $request, string $ref, bool $lock = false): DriveShare
    {
        $hash = $request->session()->get('drive_invite.'.$ref);
        abort_unless(is_string($hash), 404);

        return DriveShare::available()->where('reference', $ref)->where('token_hash', $hash)
            ->when($lock, fn ($q) => $q->lockForUpdate())->firstOrFail();
    }

    private function verified(Request $request, string $ref): DriveShare
    {
        $share = $this->lookup($request, $ref);
        abort_unless($request->session()->get('drive_access.'.$ref, 0) > now()->timestamp, 403, 'Verify your email again.');

        return $share;
    }

    public function gate(Request $request, string $ref)
    {
        $this->lookup($request, $ref);
        if ($request->session()->get('drive_access.'.$ref, 0) > now()->timestamp) {
            return redirect()->route('share.applicants', $ref);
        }

        return view('shares.verify', ['ref'=>$ref,'requested'=>$request->session()->has('drive_challenge.'.$ref)]);
    }

    private function digest(string $ref, string $challenge, string $code): string
    {
        return hash_hmac('sha256', $ref.'|'.$challenge.'|'.$code, config('app.key'));
    }

    public function sendCode(Request $request, string $ref, DriveShareMail $mail)
    {
        $challenge = bin2hex(random_bytes(24));
        $code = (string) random_int(100000, 999999);
        $share = DB::transaction(function () use ($request, $ref, $code, $challenge) {
            $share = $this->lookup($request, $ref, true);
            if ($share->code_sent_at?->gt(now()->subMinute())) {
                return null;
            }
            $share->update(['code_hash'=>$this->digest($ref, $challenge, $code),
                'code_sent_at'=>now(),'attempts'=>0]);

            return $share;
        });

        if (! $share) {
            return redirect()->route('share.gate', $ref)->withErrors(['code'=>'Wait one minute before requesting another code.']);
        }
        if (! $mail->deliver($share->recipient, new DriveAccess(code: $code))) {
            DriveShare::whereKey($share->id)->where('code_hash', $share->code_hash)->update(['code_hash'=>null]);

            return redirect()->route('share.gate', $ref)->withErrors(['code'=>'Delivery failed. Try again in a minute or contact the placement office.']);
        }
        $request->session()->put('drive_challenge.'.$ref, $challenge);

        return redirect()->route('share.gate', $ref)->with('status', 'A code was sent to the invited email address.');
    }

    public function verify(Request $request, string $ref)
    {
        // Do not flash a failed code back into old form input.
        $valid = DB::transaction(function () use ($request, $ref) {
            $share = $this->lookup($request, $ref, true);
            $challenge = $request->session()->get('drive_challenge.'.$ref);
            if (! $challenge || ! $share->code_hash || $share->attempts >= 5
                || ! $share->code_sent_at?->gt(now()->subMinutes(10))) {
                return false;
            }
            $code = $request->input('code');
            if (! is_string($code) || ! preg_match('/^[0-9]{6}$/D', $code)
                || ! hash_equals($share->code_hash, $this->digest($ref, $challenge, $code))) {
                $share->increment('attempts');
                // A new code resets `attempts`, so the link also has a lifetime limit.
                $share->increment('failed_total');
                if ($share->failed_total >= DriveShare::MAX_WRONG_CODES) {
                    $share->update(['revoked_at'=>now(),'code_hash'=>null]);
                    $share->activity('locked');
                }

                return false;
            }
            $share->update(['code_hash'=>null]);
            $share->activity('verified');

            return true;
        });
        if (! $valid) {
            return redirect()->route('share.gate', $ref)->withErrors(['code'=>'Invalid or expired code. Use your latest code or request a new one.']);
        }

        $request->session()->forget('drive_challenge.'.$ref);
        $request->session()->regenerate(true);
        $request->session()->put('drive_access.'.$ref, now()->addMinutes(30)->timestamp);

        return redirect()->route('share.applicants', $ref);
    }

    public function applicants(Request $request, string $ref, SharedApplicants $data)
    {
        $share = $this->verified($request, $ref);
        $drive = $share->drive;
        $page = $data->applicants($drive)->simplePaginate(25);
        $files = $share->include_resumes
            ? $data->downloadable($drive)->select('a.id as applicant')->get()->pluck('applicant')
            : collect();
        $available = $files->flip();
        $rows = $page->getCollection()->map(fn ($app) => [
            'fields' => $data->row($app),
            'id' => $app->id,
            'resume' => $available->has($app->id),
        ]);
        $resumeCount = $files->count();
        $packs = class_exists(ZipArchive::class) ? $files->chunk(ResumeDownload::BATCH_SIZE) : collect();
        $share->activity('opened', ['page'=>$page->currentPage(),'count'=>$page->count()]);

        return view('shares.applicants', compact('drive','ref','page','rows','share','resumeCount','packs'));
    }

    public function export(Request $request, string $ref, SharedApplicants $data)
    {
        $share = $this->verified($request, $ref);
        $file = fopen('php://temp/maxmemory:2097152', 'w+');
        $count = 0;
        foreach ($data->applicants($share->drive)->lazyById(250) as $app) {
            $row = $data->row($app);
            if ($count === 0) {
                fputcsv($file, array_keys($row), ',', '"', '');
            }
            fputcsv($file, CsvSafe::row(array_values($row)), ',', '"', '');
            $count++;
        }
        rewind($file);
        $this->verified($request, $ref)->activity('csv_download', ['count'=>$count]);

        return response()->streamDownload(function () use ($file) {
            fpassthru($file);
            fclose($file);
        }, 'drive-'.$share->drive_id.'-applicants.csv', ['Content-Type'=>'text/csv; charset=UTF-8']);
    }

    public function resume(Request $request, string $ref, int $application, SharedApplicants $data, ResumeDownload $download)
    {
        $share = $this->verified($request, $ref);
        abort_unless($share->include_resumes, 404);
        $document = $data->downloadable($share->drive)->where('a.id', $application)->firstOrFail();
        $stream = $download->file($document);
        $this->release($request, $ref, $data, [$application => $document->id], false);

        return $this->attachment($stream, $download->name($document), $document->mime_type);
    }

    public function archive(Request $request, string $ref, SharedApplicants $data, ResumeDownload $download)
    {
        $share = $this->verified($request, $ref);
        abort_unless($share->include_resumes && class_exists(ZipArchive::class), 404);
        $ids = $request->validate([
            'applications' => ['required', 'array', 'min:1', 'max:'.ResumeDownload::BATCH_SIZE],
            'applications.*' => ['integer', 'distinct', 'min:1'],
        ])['applications'];
        $documents = $data->downloadable($share->drive)->whereIn('a.id', $ids)->get();
        abort_unless($documents->count() === count($ids), 404);

        $stream = $download->archive($documents);
        $this->release($request, $ref, $data, $documents->pluck('id', 'applicant')->all(), true);
        $name = 'drive-'.$share->drive_id.'-resumes-'.$documents->first()->applicant.'-'.$documents->last()->applicant.'.zip';

        return $this->attachment($stream, $name, 'application/zip');
    }

    // Recheck the exact file set after reading storage, including any withdrawals or link revocations.
    private function release(Request $request, string $ref, SharedApplicants $data, array $expected, bool $archive): void
    {
        $share = $this->verified($request, $ref);
        abort_unless($share->include_resumes, 404);
        $current = $data->downloadable($share->drive)->whereIn('a.id', array_keys($expected))
            ->get()->pluck('id', 'applicant')->all();
        abort_unless($current === $expected, 409);

        if ($archive) {
            $share->activity('resume_archive', ['count' => count($current), 'files' => $current]);
        } else {
            $share->activity('resume_download', ['application_id' => array_key_first($current), 'document_id' => reset($current)]);
        }
    }

    private function attachment($stream, string $name, string $mime)
    {
        return response()->streamDownload(function () use ($stream) {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, $name, ['Content-Type' => $mime]);
    }

    public function leave(Request $request, string $ref)
    {
        $request->session()->forget(['drive_invite.'.$ref,'drive_access.'.$ref,'drive_challenge.'.$ref]);
        $request->session()->regenerate(true);

        return response()->view('shares.ended');
    }
}
