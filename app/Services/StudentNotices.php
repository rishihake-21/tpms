<?php

namespace App\Services;

use App\Jobs\SendStudentNoticeMail;
use App\Models\User;
use App\Notifications\PlacementNotice;
use App\Notifications\RecordReviewed;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Queue\DatabaseQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

class StudentNotices
{
    /** Laravel's database channel has persisted the notice, possibly in a transaction. */
    public function onSent(NotificationSent $event): void
    {
        if ($event->channel !== 'database' || ! $event->notifiable instanceof User) {
            return;
        }

        $data = $event->response->data;
        if (($event->notification instanceof RecordReviewed && ($data['decision'] ?? '') === 'REJECTED')
            || ($event->notification instanceof PlacementNotice && in_array($data['kind'], [
                'interview_scheduled', 'interview_rescheduled', 'interview_cancelled', 'stage_changed',
            ], true))) {
            SendStudentNoticeMail::dispatch($event->response->id)->afterCommit();
        }
    }

    /** Bulk writes bypass NotificationSent. PostgreSQL returns only newly inserted IDs, even on concurrent retries. */
    public static function insertAndMail(array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $query = DB::table('notifications');
        $sql = $query->getGrammar()->compileInsertOrIgnore($query, $rows).' returning id';
        DB::transaction(function () use ($sql, $rows) {
            $inserted = DB::selectFromWriteConnection($sql, array_merge(...array_map('array_values', $rows)));
            if (! $inserted) {
                return;
            }

            $jobs = array_map(fn ($row) => new SendStudentNoticeMail($row->id), $inserted);
            $queue = Queue::connection();
            if ($queue instanceof DatabaseQueue && $queue->getDatabase() === DB::connection()) {
                // Commit database-backed jobs and notices together so a retry cannot lose an email.
                $queue->bulk($jobs);
            } else {
                DB::afterCommit(fn () => $queue->bulk($jobs));
            }
        });
    }
}
