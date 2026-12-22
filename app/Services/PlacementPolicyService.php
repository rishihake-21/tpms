<?php

namespace App\Services;

use App\Enums\PlacementStatus;
use App\Models\Placement;
use App\Models\PlacementDrive;
use App\Models\PlacementPolicy;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlacementPolicyService
{
    public function __construct(private AuditLogger $audit) {}

    public function update(User $actor, int $version, array $settings): PlacementPolicy
    {
        return DB::transaction(function () use ($actor, $version, $settings) {
            $policy = PlacementPolicy::query()->lockForUpdate()->findOrFail(1);
            abort_if($policy->version !== $version, 409, 'Another officer changed the policy. Reload this page before saving.');

            $before = $policy->settings();
            $policy->fill($settings);
            if ($before !== $policy->settings()) {
                $policy->version++;
                $policy->save();
                $this->audit->record('placement_policy.updated', $policy, null, $before, $policy->settings(), $actor);
            }

            return $policy;
        });
    }

    /** One query per list or batch. IDs preserve issuance order, independent of verification date. */
    public function activeByStudent(array $ids): Collection
    {
        return Placement::query()->whereIn('student_id', $ids)
            ->whereIn('status', [PlacementStatus::OFFERED, PlacementStatus::PLACED])
            ->orderBy('id')->get(['id', 'student_id', 'company_id', 'status', 'ctc_lpa'])->groupBy('student_id');
    }

    /** Use the same decision for drive previews, submissions, actual offers and the TPO simulator. */
    public function decide(PlacementPolicy $policy, Collection $active, int $companyId, ?string $ctc): array
    {
        if ($policy->mode === PlacementPolicy::DRIVE_ONLY) {
            return ['allowed' => true, 'message' => 'There is no campus-wide offer limit.'];
        }
        if ($active->isEmpty()) {
            return ['allowed' => true, 'message' => 'No active offers are on record.'];
        }
        if ($policy->mode === PlacementPolicy::ONE_OFFER) {
            return ['allowed' => false, 'message' => 'The university allows one active offer. A pending offer or verified placement already fills that slot.'];
        }
        if ($active->count() > 1) {
            return ['allowed' => false, 'message' => 'The limit of two active offers has been reached.'];
        }
        if (in_array($companyId, $policy->dream_company_ids, true)) {
            return ['allowed' => true, 'message' => 'This employer qualifies for the dream company exception.'];
        }

        $percent = $policy->min_increase_percent;
        if ($percent === null) {
            return ['allowed' => false, 'message' => 'Only a designated dream company qualifies for a second offer.'];
        }

        // CTC is stored to two decimal places in LPA. Round the required increase UP to the next 0.01 LPA.
        $base = self::hundredths($active->first()->ctc_lpa);
        if ($base === 0) {
            return ['allowed' => false, 'message' => 'A positive CTC on the existing offer is required to check the increase. Contact the placement office.'];
        }
        $minimum = intdiv($base * (100 + $percent) + 99, 100);
        $required = number_format($minimum / 100, 2, '.', '');
        $allowed = self::hundredths($ctc) >= $minimum;
        $reason = $allowed
            ? "The package meets the {$percent}% increase required for a second offer."
            : "A second offer requires at least {$required} LPA ({$percent}% above the current package).";
        if (! $allowed && $ctc === null) {
            $reason .= ' The proposed CTC is missing.';
        }

        return ['allowed' => $allowed, 'message' => $reason];
    }

    private static function hundredths(?string $ctc): int
    {
        if ($ctc === null) {
            return 0;
        }
        [$whole, $part] = array_pad(explode('.', $ctc, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad($part, 2, '0');
    }

    /** All offer mutations and final applications take this row lock before reading active offers. */
    public function lockStudent(int $studentId): Student
    {
        return Student::query()->lockForUpdate()->findOrFail($studentId);
    }

    /**
     * Called inside the write transaction, before audit, stage changes or notices.
     * Recheck the whole pair in issuance order so editing either CTC cannot bypass the rule.
     */
    public function validateOffers(int $studentId, ?PlacementDrive $issuingDrive = null): void
    {
        $policy = PlacementPolicy::current(lock: true);
        if ($policy->mode === PlacementPolicy::DRIVE_ONLY) {
            return;
        }

        $offers = $this->activeByStudent([$studentId])->get($studentId);
        $latest = $offers->pop();
        if ($issuingDrive && ! $issuingDrive->allow_placed_students && $offers->contains('status', PlacementStatus::PLACED)) {
            throw ValidationException::withMessages(['placement_policy' => 'This drive does not accept students who are already placed.']);
        }

        $decision = $this->decide($policy, $offers, $latest->company_id, $latest->ctc_lpa);
        if (! $decision['allowed']) {
            throw ValidationException::withMessages(['placement_policy' => $decision['message']]);
        }
    }
}
