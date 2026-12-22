<?php

namespace App\Support;

use App\Models\Application;
use App\Models\PlacementDrive;

/** A student-specific preview. ApplicationService still checks the live data on submission. */
final readonly class DriveReadiness
{
    public string $status;

    public string $label;

    public ?string $reason;

    public function __construct(
        public PlacementDrive $drive,
        public EligibilityResult $eligibility,
        public ?Application $application,
        public array $profile,
    ) {
        $closed = $drive->applicationClosureReason();
        $needsAction = array_intersect(['INCOMPLETE', 'ACTION_REQUIRED'], array_column($profile['blockers'], 'status'));

        [$this->status, $this->label, $this->reason] = match (true) {
            $application !== null => ['APPLIED', 'Already applied', null],
            $closed !== null => ['UNAVAILABLE', 'Applications unavailable', $closed],
            $profile['locked'] => ['LOCKED', 'Profile locked', 'Contact the T&P office to unlock your profile.'],
            $eligibility->status === EligibilityResult::NOT_ELIGIBLE => ['NOT_ELIGIBLE', 'Not eligible', null],
            $needsAction !== [] => ['ACTION_REQUIRED', 'Action required', null],
            ! $profile['can_apply'] || ! $eligibility->isEligible() => ['PENDING', 'Verification pending', null],
            default => ['READY', 'Ready to apply', null],
        };
    }

    public function canApply(): bool
    {
        return $this->status === 'READY';
    }

    /** Never serialize the underlying application, documents or academic records in a list response. */
    public function toArray(): array
    {
        return [
            'can_apply' => $this->canApply(),
            'readiness' => [
                'status' => $this->status,
                'reason' => $this->reason,
                'profile_blockers' => $this->profile['blockers'],
            ],
        ];
    }
}
