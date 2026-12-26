<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class StudentUpdate extends Mailable
{
    public function __construct(public array $notice)
    {
    }

    public function build(): static
    {
        $kind = $this->notice['kind'] ?? 'rejection';
        $title = $this->notice['title'] ?? 'Action required: '.$this->notice['subject'].' rejected';
        $url = match ($kind) {
            'drive_published', 'drive_reminder' => route('student.drives.show', $this->notice['drive_id']),
            'rejection' => route('student.notifications'),
            'interview_scheduled', 'interview_rescheduled', 'interview_cancelled', 'interview_reminder'
                => route('student.applications').'#interviews',
            default => route('student.applications'),
        };

        return $this->subject(preg_replace('/[\r\n]+/', ' ', $title))
            ->view('mail.student-update', [
                'title' => $title,
                'url' => $url,
                'messageText' => match ($kind) {
                    'rejection' => 'Review the reason in your portal, correct the submission and resubmit it for verification.',
                    'stage_changed' => 'Your application has moved to a new stage. Check the portal for details and next steps.',
                    default => $this->notice['body'],
                },
            ]);
    }
}
