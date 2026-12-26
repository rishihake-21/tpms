<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmailVerificationController extends Controller
{
    public function verify(EmailVerificationRequest $request): RedirectResponse
    {
        $request->fulfill();

        return redirect()->route('student.dashboard')->with('status', 'Your email is verified.');
    }

    public function resend(Request $request): RedirectResponse|JsonResponse
    {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->user()->sendEmailVerificationNotification();
        }

        return $request->expectsJson()
            ? response()->json(['email_verified' => $request->user()->hasVerifiedEmail()])
            : back()->with('verification_sent', true);
    }
}
