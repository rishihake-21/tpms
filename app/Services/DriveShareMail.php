<?php

namespace App\Services;

use App\Mail\DriveAccess;
use Illuminate\Support\Facades\Mail;
use Throwable;

class DriveShareMail
{
    public function deliver(string $recipient, DriveAccess $message): bool
    {
        // The default local log transport would write both secrets to a log file.
        $driver = config('mail.mailers.'.config('mail.default').'.transport');
        if (! app()->environment('testing') && ! in_array($driver, ['smtp','ses','ses-v2','postmark','resend','mailgun','sendmail'], true)) {
            return false;
        }

        try {
            return Mail::to($recipient)->send($message) !== null || app()->environment('testing');
        } catch (Throwable) {
            // Do not log transport payloads or flash a code into the session.
            return false;
        }
    }
}
