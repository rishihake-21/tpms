<?php

namespace App\Services;

use App\Enums\DriveStatus;
use App\Models\Interview;
use App\Models\PlacementDrive;
use App\Models\User;
use App\Notifications\PlacementNotice;
use Illuminate\Notifications\DatabaseNotification;
use Ramsey\Uuid\Uuid;

class StudentReminders
{
    public function __construct(private EligibilityEngine $engine)
    {
    }

    public function send(): void
    {
        foreach (PlacementDrive::closingWithin(24)->get() as $drive) {
            $this->engine->unappliedCandidates($drive)->chunkById(500, function ($students) use ($drive) {
                $deadline = $drive->application_deadline->copy()->setTimezone(config('tpms.timezone'));
                $key = "drive:$drive->id:".$deadline->timestamp;
                // Most students were already reminded by an earlier scheduler run.
                $ids = $students->map(fn ($student) => $this->id($student->user_id, $key));
                $sent = DatabaseNotification::whereIn('id', $ids)->pluck('notifiable_id')->flip();
                $students = $students->reject(fn ($student) => $sent->has($student->user_id));
                $results = $this->engine->evaluateMany($students, $drive);
                $rows = [];
                foreach ($students as $student) {
                    if ($results[$student->id]->isEligible()) {
                        $rows[] = $this->row($student->user_id, $key, [
                            'kind' => 'drive_reminder',
                            'drive_id' => $drive->id,
                            'deadline' => $deadline->timestamp,
                            'title' => 'Applications closing soon: '.$drive->company->name.' - '.$drive->title,
                            'body' => 'Review your profile and apply by '.$deadline->format('j M Y, g:i A e').'.',
                        ]);
                    }
                }
                StudentNotices::insertAndMail($rows);
            });
        }

        Interview::upcoming()->where('starts_at', '>', now())
            ->where('starts_at', '<=', now()->addMinutes(config('tpms.interview_reminder_minutes')))
            ->with(['student.user', 'application.drive.company'])
            ->chunkById(500, function ($slots) {
                $rows = [];
                foreach ($slots as $slot) {
                    if (! $slot->student->user->is_active || ! $this->activeSlot($slot)) {
                        continue;
                    }
                    $drive = $slot->application->drive;
                    $rows[] = $this->row($slot->student->user_id, "interview:$slot->id:$slot->version", [
                        'kind' => 'interview_reminder',
                        'interview_id' => $slot->id,
                        'version' => $slot->version,
                        'drive_id' => $drive->id,
                        'application_id' => $slot->application_id,
                        'title' => Interview::ROUNDS[$slot->round].' interview soon: '.$drive->company->name,
                        'body' => $drive->title.' · '.$slot->timeLabel().' '.config('tpms.timezone').' · '.$slot->venue,
                    ]);
                }
                StudentNotices::insertAndMail($rows);
            });
    }

    /** Recheck time-sensitive messages when a delayed worker picks them up. */
    public function stillRelevant(User $user, array $data): bool
    {
        $kind = $data['kind'] ?? null;
        if (in_array($kind, ['drive_reminder', 'drive_published'], true)) {
            $drive = PlacementDrive::acceptingApplications()->withExists('departments')->find($data['drive_id']);
            if (! $drive) {
                return false;
            }

            $candidate = $this->engine->unappliedCandidates($drive)->where('user_id', $user->id);
            if ($kind === 'drive_published') {
                return $candidate->exists();
            }

            $student = $candidate->first();

            return $student && $drive->application_deadline->timestamp === $data['deadline']
                && $this->engine->evaluate($student, $drive)->isEligible();
        }

        if (isset($data['interview_id'])) {
            $slot = Interview::with(['application.drive.company', 'student'])->find($data['interview_id']);

            return $slot && $slot->student->user_id === $user->id && $slot->version === $data['version']
                && ($kind === 'interview_cancelled' || $this->activeSlot($slot));
        }

        return true;
    }

    private function activeSlot(Interview $slot): bool
    {
        return ! $slot->cancelled_at && $slot->starts_at->isFuture()
            && in_array($slot->application->drive->status, [DriveStatus::PUBLISHED, DriveStatus::CLOSED], true)
            && in_array($slot->round, Interview::roundsFor($slot->application->stage), true);
    }

    private function id(int $userId, string $key): string
    {
        return (string) Uuid::uuid5(Uuid::NAMESPACE_URL, "tpms:reminder:$key:$userId");
    }

    private function row(int $userId, string $key, array $data): array
    {
        return [
            'id' => $this->id($userId, $key),
            'type' => PlacementNotice::class,
            'notifiable_type' => User::class,
            'notifiable_id' => $userId,
            'data' => json_encode($data, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}
