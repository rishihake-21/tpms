<?php

namespace App\Jobs;

use App\Enums\Role;
use App\Mail\StudentUpdate;
use App\Models\User;
use App\Services\StudentReminders;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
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
        // Resolve the current address and account status together with the saved notice.
        $user = User::query()->join('notifications', 'notifications.notifiable_id', '=', 'users.id')
            ->where('notifications.id', $this->noticeId)->where('notifications.notifiable_type', User::class)
            ->where('users.role', Role::STUDENT)->where('users.is_active', true)
            ->whereNotNull('users.email_verified_at')
            ->first(['users.id', 'users.name', 'users.email', 'notifications.data as notice_data']);

        if (! $user) {
            return;
        }

        $data = json_decode($user->notice_data, true, flags: JSON_THROW_ON_ERROR);
        if ($reminders->stillRelevant($user, $data)) {
            Mail::to($user)->send(new StudentUpdate($data));
        }
    }
}
