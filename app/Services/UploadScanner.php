<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class UploadScanner
{
    public function check(UploadedFile $file, string $field): void
    {
        if (app()->environment('local', 'testing') && ! config('tpms.scan_uploads')) {
            return;
        }

        try {
            $result = Process::timeout(30)->run([
                config('tpms.clamav_binary'), '--no-summary', $file->getRealPath(),
            ]);
        } catch (RuntimeException $exception) {
            report($exception);
            abort(503, 'File scanning is unavailable. Please try again later.');
        }

        if ($result->exitCode() === 1) {
            throw ValidationException::withMessages([$field => 'The scanner detected a threat. Upload a clean file.']);
        }

        if (! $result->successful()) {
            Log::error('Upload scan failed', ['exit_code' => $result->exitCode()]);
            abort(503, 'File scanning is unavailable. Please try again later.');
        }
    }
}
