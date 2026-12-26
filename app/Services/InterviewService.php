<?php

namespace App\Services;

use App\Enums\ApplicationStage;
use App\Enums\DriveStatus;
use App\Models\Application;
use App\Models\Interview;
use App\Models\PlacementDrive;
use App\Models\User;
use App\Notifications\PlacementNotice;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InterviewService
{
    public function __construct(private AuditLogger $audit) {}

    /** A preview reserves nothing. A save repeats all checks while holding the relevant locks. */
    public function schedule(User $actor, int $driveId, array $data, bool $preview = false, ?Interview $existing = null): Collection
    {
        try {
            return DB::transaction(function () use ($actor, $driveId, $data, $preview, $existing) {
                $drive = PlacementDrive::query()->with('company')
                    ->when(! $preview, fn ($q) => $q->sharedLock())->findOrFail($driveId);
                abort_unless(in_array($drive->status, [DriveStatus::PUBLISHED, DriveStatus::CLOSED], true)
                    && $drive->company?->is_active, 409, 'This drive is unavailable for scheduling.');

                $ids = $existing ? [$existing->application_id] : array_map('intval', $data['application_ids']);
                // Lock in ID order, then assign times in the order the officer selected the candidates.
                $applications = $drive->applications()->whereIn('id', $ids)->orderBy('id')
                    ->when(! $preview, fn ($q) => $q->lockForUpdate())
                    ->with('student.user')->get()->keyBy('id');

                if ($applications->count() !== count($ids)) {
                    throw ValidationException::withMessages(['application_ids' => 'Select distinct applications belonging to this drive.']);
                }
                if ($existing) {
                    $existing = $this->lockForChange($existing->id, (int) $data['version']);
                }

                $start = $this->start($data['starts_at']);
                $minutes = (int) $data['duration_minutes'];
                $round = $existing?->round ?? $data['round'];
                $conflicts = $this->potentialConflicts($applications, $start, $start->addMinutes($minutes * count($ids)),
                    $data['venue'], $round, $existing?->id);

                $slots = collect();
                $errors = [];
                foreach ($ids as $index => $id) {
                    $application = $applications->get($id);
                    $application->setRelation('drive', $drive);
                    $from = $start->addMinutes($minutes * $index);
                    $until = $from->addMinutes($minutes);
                    $problem = $this->conflict($application, $round, $from, $until, $conflicts);
                    if ($problem) {
                        $errors[] = $application->student->full_name.' ('.$application->student->university_id.') — '.$problem;

                        continue;
                    }
                    $slot = $existing ?? new Interview([
                        'student_id' => $application->student_id, 'application_id' => $id,
                        'round' => $round, 'created_by' => $actor->id, 'version' => 1,
                    ]);
                    $slot->setRelation('application', $application);
                    $slot->setRelation('student', $application->student);
                    $slot->fill(['starts_at' => $from, 'ends_at' => $until, 'venue' => $data['venue']]);
                    $slots->push($slot);
                }
                if ($errors !== []) {
                    throw ValidationException::withMessages(['schedule' => $errors]);
                }

                if (! $preview) {
                    foreach ($slots as $slot) {
                        if ($existing) {
                            abort_unless($slot->isDirty(['starts_at', 'ends_at', 'venue']), 422, 'Change the time or venue before saving.');
                            $slot->version++;
                        }
                        $this->saveAndNotify($slot, $actor, $existing ? 'rescheduled' : 'scheduled');
                    }
                }

                return $slots;
            }, 3);
        } catch (QueryException $e) {
            // PostgreSQL exclusion violations can occur if another officer booked after the preview.
            if ($e->getCode() === '23P01') {
                abort(409, 'Another booking now overlaps this student or venue. Refresh the schedule and try again.');
            }
            throw $e;
        }
    }

    private function start(string $value): CarbonImmutable
    {
        $local = CarbonImmutable::createFromFormat('!Y-m-d\\TH:i', $value, config('tpms.timezone'));
        if ($local->format('Y-m-d\\TH:i') !== $value || $local->lte(now())) {
            throw ValidationException::withMessages(['starts_at' => 'Choose a future start time in the campus time zone.']);
        }

        return $local->utc();
    }

    /** One lookup covers all candidates, the venue and existing bookings of the same round. */
    private function potentialConflicts(Collection $apps, CarbonImmutable $start, CarbonImmutable $end,
        string $venue, string $round, ?int $except): Collection
    {
        return Interview::query()->upcoming()
            ->when($except, fn (Builder $q) => $q->whereKeyNot($except))
            ->where(function (Builder $query) use ($apps, $start, $end, $venue, $round) {
                $query->where(fn (Builder $q) => $q->where('round', $round)->whereIn('application_id', $apps->keys()))
                    ->orWhere(fn (Builder $q) => $q->where('starts_at', '<', $end)->where('ends_at', '>', $start)
                        ->where(fn (Builder $scope) => $scope->whereIn('student_id', $apps->pluck('student_id'))
                            ->orWhereRaw('venue_key = lower(?)', [$venue])));
            })
            ->select('interviews.*')->selectRaw('venue_key = lower(?) AS same_venue', [$venue])
            ->orderBy('starts_at')->get();
    }

    private function conflict(Application $app, string $round, CarbonImmutable $from, CarbonImmutable $until, Collection $bookings): ?string
    {
        if (! in_array($round, Interview::roundsFor($app->stage), true)) {
            return 'This round is unavailable at the current application stage.';
        }

        foreach ($bookings as $other) {
            if ($other->application_id === $app->id && $other->round === $round) {
                return 'This round is already scheduled for '.$other->timeLabel().'. Use Reschedule to change it.';
            }
            if ($other->starts_at->lt($until) && $other->ends_at->gt($from)) {
                if ($other->student_id === $app->student_id) {
                    return 'The student already has an interview at '.$other->timeLabel().'.';
                }
                if ($other->same_venue) {
                    return $other->venue.' is already reserved for '.$other->timeLabel().'.';
                }
            }
        }

        return null;
    }

    public function cancel(User $actor, int $id, int $version, string $reason): void
    {
        DB::transaction(function () use ($actor, $id, $version, $reason) {
            $this->cancelSlot($this->lockForChange($id, $version), $actor, $reason);
        });
    }

    private function lockForChange(int $id, int $version): Interview
    {
        $slot = Interview::query()->lockForUpdate()->findOrFail($id);
        abort_if($slot->version !== $version || $slot->cancelled_at !== null, 409, 'This interview has changed. Refresh the schedule.');
        abort_if($slot->starts_at->lte(now()), 409, 'Only future interviews can be changed.');

        return $slot;
    }

    /** Called inside the existing stage-change or drive-cancellation transaction. */
    public function releaseForStage(array $applicationIds, ApplicationStage $stage, User $actor): void
    {
        $this->release(Interview::query()->whereIn('application_id', $applicationIds)
            ->whereNotIn('round', Interview::roundsFor($stage)), $actor,
            'Application stage changed to '.str_replace('_', ' ', $stage->value).'.');
    }

    public function releaseForDrive(int $driveId, User $actor): void
    {
        $this->release(Interview::query()->forDrive($driveId), $actor, 'The placement drive was cancelled.');
    }

    private function release(Builder $query, User $actor, string $reason): void
    {
        $query->upcoming()->with(['student.user', 'application.drive.company'])->lockForUpdate()
            ->chunkById(100, function ($slots) use ($actor, $reason) {
                foreach ($slots as $slot) {
                    $this->cancelSlot($slot, $actor, $reason);
                }
            });
    }

    private function cancelSlot(Interview $slot, User $actor, string $reason): void
    {
        $slot->fill(['cancelled_at' => now(), 'cancelled_by' => $actor->id, 'cancellation_reason' => $reason]);
        $slot->version++;
        $this->saveAndNotify($slot, $actor, 'cancelled');
    }

    private function saveAndNotify(Interview $slot, User $actor, string $action): void
    {
        $before = $slot->exists ? $slot->getOriginal() : null;
        $slot->save();
        $this->audit->record('interview.'.$action, $slot, $slot->student_id, $before, AuditLogger::snapshot($slot), $actor);

        // PlacementNotice uses the database channel. A rolled-back batch must leave no notices.
        $drive = $slot->application->drive;
        $slot->student->user->notify(new PlacementNotice(
            'interview_'.$action,
            Interview::ROUNDS[$slot->round].' interview '.$action.' · '.$drive->company->name,
            implode(' · ', array_filter([$drive->title, $slot->timeLabel(), config('tpms.timezone'), $slot->venue, $slot->cancellation_reason])),
            ['interview_id' => $slot->id, 'version' => $slot->version, 'application_id' => $slot->application_id, 'drive_id' => $drive->id],
        ));
    }
}
