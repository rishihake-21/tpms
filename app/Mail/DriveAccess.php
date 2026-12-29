<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class DriveAccess extends Mailable
{
    // Sent synchronously. Do not serialize the invitation or code into queue payloads.
    public function __construct(
        public readonly ?string $link = null,
        public readonly ?string $code = null,
    ) {
    }

    public function build(): self
    {
        return $this->subject($this->code ? 'Your applicant access code' : 'Invitation to review campus applicants')
            ->text('shares.email');
    }
}
