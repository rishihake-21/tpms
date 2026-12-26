<?php

namespace App\Jobs;

use App\Enums\Role;
use App\Mail\StudentUpdate;
use App\Models\User;
use App\Services\StudentReminders;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Mail;

class SendStudentNoticeMail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public array $backoff = [30, 120];

    public function __construct(public string $noticeId)
    {
    }

    public function handle(StudentReminders $reminders): void
    {
        $notice = DatabaseNotification::find($this->noticeId);
        if ($notice?->notifiable_type !== User::class) {
            return;
        }

        $user = User::where('role', Role::STUDENT)->where('is_active', true)
            ->whereNotNull('email_verified_at')->find($notice->notifiable_id);

        if ($user && $reminders->stillRelevant($user, $notice->data)) {
            Mail::to($user)->send(new StudentUpdate($notice->data));
        }
    }
}
