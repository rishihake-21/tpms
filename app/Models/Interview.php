<?php

namespace App\Models;

use App\Enums\ApplicationStage;
use App\Support\StageTransitions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Interview extends Model
{
    public const ROUNDS = ['APTITUDE' => 'Aptitude', 'TECHNICAL' => 'Technical', 'HR' => 'HR'];

    protected $guarded = ['id', 'venue_key'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'version' => 'integer',
        ];
    }

    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** Include in-progress interviews until their ending instant. */
    public function scopeUpcoming(Builder $query): Builder
    {
        return $query->whereNull('cancelled_at')->where('ends_at', '>', now());
    }

    public function scopeForDrive(Builder $query, int $driveId): Builder
    {
        return $query->whereHas('application', fn (Builder $q) => $q->where('drive_id', $driveId));
    }

    public static function roundsFor(ApplicationStage $stage): array
    {
        if (! $stage->isInRecruitment()) {
            return [];
        }

        $stages = [$stage, ...StageTransitions::allowedNext($stage)];

        return array_values(array_intersect(array_keys(self::ROUNDS), array_column($stages, 'value')));
    }

    public function timeLabel(): string
    {
        $tz = config('tpms.timezone');
        $start = $this->starts_at->setTimezone($tz);
        $end = $this->ends_at->setTimezone($tz);

        return $start->format('j M Y, g:i A').' – '.$end->format($start->isSameDay($end) ? 'g:i A' : 'j M Y, g:i A');
    }

    /** Explicit fields keep staff IDs and private cancellation metadata out of student responses. */
    public function summary(): array
    {
        return [
            'id' => $this->id,
            'application_id' => $this->application_id,
            'round' => $this->round,
            'venue' => $this->venue,
            'starts_at' => $this->starts_at,
            'ends_at' => $this->ends_at,
            'time_label' => $this->timeLabel(),
            'timezone' => config('tpms.timezone'),
        ];
    }
}
