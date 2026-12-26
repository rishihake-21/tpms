<?php

namespace App\Jobs;

use App\Models\PlacementDrive;
use App\Models\User;
use App\Notifications\PlacementNotice;
use App\Services\EligibilityEngine;
use App\Services\StudentNotices;
use App\Support\EligibilityResult;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/**
 * After publishing: tell students the drive exists.
 * ELIGIBLE students are told they can apply; VERIFICATION_PENDING students are told what to get verified.
 * NOT_ELIGIBLE students are not notified (they can still see the reasons under scope=all).
 */
class NotifyEligibleStudents implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;
    public int $tries = 3;

    public function __construct(public int $driveId)
    {
    }

    public function handle(EligibilityEngine $engine): void
    {
        $drive = PlacementDrive::query()->with(['company:id,name,is_active', 'eligibility', 'branches', 'departments'])->find($this->driveId);
        if ($drive === null || $drive->applicationClosureReason() !== null) {
            return;
        }

        $engine->candidateQuery($drive)
            ->select(['id', 'user_id', 'graduation_year', 'department_id', 'admission_type', 'current_semester', 'opted_out_of_placement'])
            ->chunkById(500, function ($students) use ($engine, $drive) {
                $results = $engine->evaluateMany($students, $drive);
                $userIds = $students->pluck('user_id')->all();

                // Fetch already notified user IDs for this chunk in 1 query instead of N queries
                $alreadyNotifiedUserIds = $this->alreadyNotifiedUserIds($userIds, $drive->id);

                $now = now();
                $inserts = [];

                foreach ($students as $student) {
                    $result = $results[$student->id];
                    if ($result->status === EligibilityResult::NOT_ELIGIBLE) {
                        continue;
                    }

                    // Re-runs (a retried job) must not deliver the same drive notice twice.
                    if (isset($alreadyNotifiedUserIds[$student->user_id])) {
                        continue;
                    }

                    $inserts[] = [
                        'id' => (string) Uuid::uuid5(Uuid::NAMESPACE_URL, "tpms:published:$drive->id:$student->user_id"),
                        'type' => PlacementNotice::class,
                        'notifiable_type' => User::class,
                        'notifiable_id' => $student->user_id,
                        'data' => json_encode([
                            'kind' => 'drive_published',
                            'title' => 'New drive: ' . $drive->company->name . ' - ' . $drive->title,
                            'body' => $result->isEligible()
                                ? 'You are eligible. Apply before the deadline.'
                                : 'Complete verification to become eligible: ' . implode(' ', $result->reasons()),
                            'drive_id' => $drive->id,
                            'eligibility' => $result->status,
                        ]),
                        'read_at' => null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                StudentNotices::insertAndMail($inserts);
            });
    }

    /**
     * @param  list<int>  $userIds
     * @return array<int, true>
     */
    private function alreadyNotifiedUserIds(array $userIds, int $driveId): array
    {
        if ($userIds === []) {
            return [];
        }

        $ids = DB::table('notifications')
            ->where('notifiable_type', User::class)
            ->whereIn('notifiable_id', $userIds)
            ->where('type', PlacementNotice::class)
            ->whereRaw("data::jsonb->>'kind' = ? AND data::jsonb->>'drive_id' = ?", ['drive_published', (string) $driveId])
            ->distinct()
            ->pluck('notifiable_id');

        $notified = [];
        foreach ($ids as $id) {
            $notified[(int) $id] = true;
        }

        return $notified;
    }
}
