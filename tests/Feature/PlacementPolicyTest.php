<?php

namespace Tests\Feature;

use App\Jobs\NotifyEligibleStudents;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Placement;
use App\Models\PlacementDrive;
use App\Models\PlacementPolicy;
use App\Models\Student;
use App\Services\EligibilityEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesDriveFixtures;
use Tests\TestCase;

class PlacementPolicyTest extends TestCase
{
    use CreatesDriveFixtures, RefreshDatabase;

    private const URL = '/api/tpo/placement-policy';

    private Student $student;

    private PlacementDrive $first;

    private PlacementDrive $next;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpDrives();
        $this->student = $this->makeReady($this->makeStudent());
        $this->first = $this->drive();
        $this->next = $this->drive(override: ['allow_placed_students' => true, 'ctc_lpa' => 9]);
        $this->actingAs($this->tpo);
    }

    private function configure(string $mode, ?int $increase = null, array $companies = []): void
    {
        $this->actingAs($this->tpo)->putJson(self::URL, [
            'version' => PlacementPolicy::current()->version, 'mode' => $mode,
            'min_increase_percent' => $increase, 'dream_company_ids' => $companies,
        ])->assertOk()->assertJsonPath('data.mode', $mode);
    }

    private function manual(PlacementDrive $drive, ?string $ctc = '6.00', string $status = 'OFFERED'): array
    {
        return [
            'student_id' => $this->student->id, 'company_id' => $drive->company_id,
            'role_title' => $drive->title, 'ctc_lpa' => $ctc, 'status' => $status,
            'offer_date' => now()->toDateString(),
        ];
    }

    private function offer(PlacementDrive $drive, ?string $ctc = '6.00', string $status = 'OFFERED'): int
    {
        return $this->actingAs($this->tpo)->postJson('/api/tpo/placements', $this->manual($drive, $ctc, $status))
            ->assertCreated()->json('data.id');
    }

    private function selected(PlacementDrive $drive): Application
    {
        return Application::create([
            'drive_id' => $drive->id, 'student_id' => $this->student->id,
            'stage' => 'SELECTED', 'applied_at' => now(), 'stage_updated_at' => now(), 'data_snapshot' => [],
        ]);
    }

    public function test_only_tpo_can_read_preview_and_change_the_campus_policy(): void
    {
        $this->get(route('tpo.placements'))->assertOk()->assertSee(route('tpo.placement-policy'));
        $this->get(route('tpo.placement-policy'))->assertOk()->assertSee('Test a second offer')->assertSee($this->next->company->name);
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.mode', 'DRIVE_ONLY')->assertJsonPath('data.version', 1);
        foreach ([$this->makeCoordinator(), $this->student->user] as $user) {
            $this->actingAs($user)->get(route('tpo.placement-policy'))->assertForbidden();
            $this->getJson(self::URL)->assertForbidden();
            $this->putJson(self::URL, ['mode' => 'ONE_OFFER', 'version' => 1])->assertForbidden();
            $this->postJson(self::URL.'/preview')->assertForbidden();
        }
        $this->assertSame('DRIVE_ONLY', PlacementPolicy::current()->mode);
    }

    public function test_settings_require_valid_exceptions_and_active_distinct_companies(): void
    {
        $id = $this->first->company_id;
        $this->next->company->update(['is_active' => false]);
        foreach ([
            ['mode' => 'UNKNOWN'], ['mode' => 'SECOND_OFFER'], ['min_increase_percent' => 0],
            ['min_increase_percent' => 12.5], ['min_increase_percent' => 1001],
            ['dream_company_ids' => [$this->next->company_id]], ['dream_company_ids' => [$id, $id]],
            ['dream_company_ids' => ['not-an-id']], ['dream_company_ids' => [999999]],
            ['mode' => 'ONE_OFFER', 'min_increase_percent' => 50],
            ['mode' => 'DRIVE_ONLY', 'dream_company_ids' => [$id]],
        ] as $invalid) {
            $this->putJson(self::URL, $invalid + ['mode' => 'SECOND_OFFER', 'version' => 1])->assertUnprocessable();
        }
        $this->putJson(self::URL, ['mode' => 'ONE_OFFER'])->assertUnprocessable();
        $this->assertSame(1, PlacementPolicy::current()->version);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'placement_policy.updated']);
    }

    public function test_policy_changes_are_versioned_and_audited_and_stale_updates_are_rejected(): void
    {
        $this->configure('SECOND_OFFER', 50, [$this->next->company_id]);
        $this->putJson(self::URL, ['version' => 1, 'mode' => 'ONE_OFFER'])->assertConflict();
        $this->configure('SECOND_OFFER', 50, [$this->next->company_id]);
        $this->getJson(self::URL)->assertJsonPath('data.version', 2)->assertJsonPath('data.min_increase_percent', 50)
            ->assertJsonPath('data.dream_company_ids', [$this->next->company_id]);
        $audit = AuditLog::query()->where('action', 'placement_policy.updated')->sole();
        $this->assertSame('DRIVE_ONLY', $audit->old_values['mode']);
        $this->assertSame('SECOND_OFFER', $audit->new_values['mode']);
        $this->assertSame($this->tpo->id, $audit->actor_id);
        $this->configure('DRIVE_ONLY');
        $this->assertSame([], PlacementPolicy::current()->dream_company_ids);
        $this->assertNull(PlacementPolicy::current()->min_increase_percent);
    }

    public function test_unsaved_preview_rounds_up_fractional_thresholds_and_never_changes_data(): void
    {
        $payload = ['mode' => 'SECOND_OFFER', 'min_increase_percent' => 50, 'company_id' => $this->next->company_id,
            'current_ctc' => '6.01', 'proposed_ctc' => '9.01'];
        $this->postJson(self::URL.'/preview', $payload)->assertOk()->assertJsonPath('data.allowed', false)->assertSee('9.02 LPA');
        $this->postJson(self::URL.'/preview', ['proposed_ctc' => '9.02'] + $payload)->assertOk()->assertJsonPath('data.allowed', true);
        $this->postJson(self::URL.'/preview', ['dream_company_ids' => [$this->next->company_id]] + $payload)
            ->assertOk()->assertJsonPath('data.allowed', true)->assertSee('dream company');
        $this->postJson(self::URL.'/preview', ['current_ctc' => '6.001'] + $payload)->assertUnprocessable();
        $this->assertSame('DRIVE_ONLY', PlacementPolicy::current()->mode);
        $this->assertDatabaseCount('placements', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'placement_policy.updated']);
    }

    public function test_one_offer_blocks_stale_student_submissions_and_updates_tpo_lists_and_notifications_until_declined(): void
    {
        $this->configure('ONE_OFFER');
        $id = $this->next->id;
        $this->actingAs($this->student->user)->get(route('student.drives.apply', $id))->assertOk()->assertSee('Ready to apply');
        $pending = $this->offer($this->first);
        $this->getJson("/api/tpo/drives/$id/eligible-students")->assertOk()->assertJsonPath('data.0.eligibility.status', 'NOT_ELIGIBLE');
        $this->getJson("/api/tpo/drives/$id/eligibility-summary")->assertOk()->assertJsonPath('data.failed_criteria.placement_policy', 1);
        (new NotifyEligibleStudents($id))->handle(app(EligibilityEngine::class));
        $this->assertDatabaseCount('notifications', 1);

        $this->actingAs($this->student->user)->getJson('/api/student/drives')->assertJsonCount(0, 'data');
        $this->getJson("/api/student/drives/$id")->assertJsonPath('data.can_apply', false)->assertSee('one active offer');
        $this->get(route('student.drives.show', $id))->assertOk()->assertSee('one active offer');
        $this->postJson("/api/student/drives/$id/apply")->assertUnprocessable()->assertJsonValidationErrors('eligibility');
        $this->assertDatabaseCount('applications', 0);

        $this->actingAs($this->tpo)->postJson("/api/tpo/placements/$pending/decline")->assertOk();
        $this->actingAs($this->student->user)->postJson("/api/student/drives/$id/apply", $this->consentPayload())->assertCreated();
        $checks = Application::query()->sole()->data_snapshot['eligibility']['checks'];
        $this->assertSame(2, collect($checks)->firstWhere('criterion', 'placement_policy')['policy_version']);
    }

    public function test_strict_policy_prevents_duplicate_manual_or_campus_offers_without_partial_changes(): void
    {
        $app = $this->selected($this->next);
        $this->configure('ONE_OFFER');
        $first = $this->offer($this->first);
        $this->postJson("/api/tpo/placements/$first/verify")->assertOk();
        $this->postJson("/api/tpo/applications/{$app->id}/offer", ['ctc_lpa' => 30])
            ->assertUnprocessable()->assertJsonValidationErrors('placement_policy');
        foreach (['OFFERED', 'PLACED'] as $status) {
            $this->postJson('/api/tpo/placements', $this->manual($this->next, '20', $status))
                ->assertUnprocessable()->assertJsonValidationErrors('placement_policy');
        }
        $this->assertDatabaseCount('placements', 1);
        $this->assertSame('SELECTED', $app->fresh()->stage->value);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'placement.offer_recorded']);
        $this->assertDatabaseCount('application_status_history', 0);
    }

    public function test_lower_end_of_drive_range_and_actual_offer_both_have_to_meet_the_increase(): void
    {
        $this->configure('SECOND_OFFER', 50);
        $this->offer($this->first, '6.01', 'PLACED');
        $this->next->update(['ctc_lpa' => '9.01', 'ctc_max_lpa' => '15.00']);
        $url = "/api/student/drives/{$this->next->id}";
        $this->actingAs($this->student->user)->getJson($url)->assertJsonPath('data.can_apply', false)->assertSee('9.02 LPA');
        $this->next->update(['ctc_lpa' => '9.02']);
        $this->getJson($url)->assertJsonPath('data.can_apply', true);
        $id = $this->postJson($url.'/apply', $this->consentPayload())->assertCreated()->json('data.id');
        Application::findOrFail($id)->update(['stage' => 'SELECTED']);
        $this->actingAs($this->tpo)->postJson("/api/tpo/applications/$id/offer", ['ctc_lpa' => 9.01])
            ->assertUnprocessable()->assertSee('9.02 LPA');
        $this->postJson("/api/tpo/applications/$id/offer")->assertCreated();
        $this->postJson('/api/tpo/placements', $this->manual($this->next, '40'))->assertUnprocessable()->assertSee('two active offers');
        $this->assertDatabaseCount('placements', 2);
    }

    public function test_dream_company_exception_handles_missing_ctc_but_never_bypasses_drive_or_academic_rules(): void
    {
        $this->configure('SECOND_OFFER', 50, [$this->next->company_id]);
        $this->offer($this->first, null, 'PLACED');
        $this->next->update(['ctc_lpa' => null]);
        $engine = app(EligibilityEngine::class);
        $this->assertTrue($engine->evaluate($this->student, $this->next)->isEligible());
        $this->actingAs($this->student->user)->get(route('student.drives.show', $this->next))->assertOk()
            ->assertSee('dream company exception')->assertDontSee('dream_company_ids');
        $this->actingAs($this->tpo);
        $this->assertContains('placement_policy', $engine->evaluate($this->student, $this->first)->failedCriteria());
        $this->next->update(['allow_placed_students' => false]);
        $this->assertContains('already_placed', $engine->evaluate($this->student, $this->next)->failedCriteria());
        $app = $this->selected($this->next);
        $this->postJson("/api/tpo/applications/{$app->id}/offer")->assertUnprocessable()->assertSee('already placed');
        $this->next->update(['allow_placed_students' => true]);
        $this->next->eligibility->update(['min_cgpa' => '9.90']);
        $this->assertContains('min_cgpa', $engine->evaluate($this->student, $this->next)->failedCriteria());
        $this->offer($this->next, null);
        $this->postJson('/api/tpo/placements', $this->manual($this->next, null))->assertUnprocessable()->assertSee('two active offers');
    }

    public function test_a_missing_or_zero_package_cannot_satisfy_the_salary_exception(): void
    {
        $this->configure('SECOND_OFFER', 25);
        $id = $this->offer($this->first, '0');
        $this->postJson('/api/tpo/placements', $this->manual($this->next, '20'))->assertUnprocessable()->assertSee('positive CTC');
        $this->patchJson("/api/tpo/placements/$id", ['ctc_lpa' => '6.00'])->assertOk();
        $this->postJson('/api/tpo/placements', $this->manual($this->next, null))->assertUnprocessable()->assertSee('CTC is missing');
    }

    public function test_edited_packages_recheck_both_sides_and_verification_order_does_not_change_the_rule(): void
    {
        $this->configure('SECOND_OFFER', 50);
        $first = $this->offer($this->first);
        $second = $this->offer($this->next, '9.00');
        $this->patchJson("/api/tpo/placements/$second", ['ctc_lpa' => 8.99])->assertUnprocessable();
        $this->patchJson("/api/tpo/placements/$first", ['ctc_lpa' => 6.01])->assertUnprocessable();
        $this->assertSame('6.00', Placement::findOrFail($first)->ctc_lpa);
        $this->assertSame('9.00', Placement::findOrFail($second)->ctc_lpa);
        $this->postJson("/api/tpo/placements/$second/verify")->assertOk();
        $this->postJson("/api/tpo/placements/$first/verify")->assertOk();
        $this->assertSame(2, Placement::where('status', 'PLACED')->count());
    }

    public function test_a_new_limit_preserves_history_but_blocks_verification_until_the_extra_offer_is_declined(): void
    {
        $first = $this->offer($this->first);
        $second = $this->offer($this->next);
        $this->configure('ONE_OFFER');
        $this->postJson("/api/tpo/placements/$second/verify")->assertUnprocessable();
        $this->assertSame(2, Placement::where('status', 'OFFERED')->count());
        $this->postJson("/api/tpo/placements/$first/decline")->assertOk();
        $this->postJson("/api/tpo/placements/$second/verify")->assertOk();
        $this->assertDatabaseCount('placements', 2);
    }

    public function test_dream_only_policy_applies_to_whole_batches_without_per_student_queries(): void
    {
        $this->configure('SECOND_OFFER', null, [$this->next->company_id]);
        $this->offer($this->first);
        $other = $this->makeReady($this->makeStudent('OTHER'));
        $engine = app(EligibilityEngine::class);
        $this->first->load('eligibility', 'departments', 'branches');
        DB::enableQueryLog();
        $results = $engine->evaluateMany(collect([$this->student, $other]), $this->first);
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertSame(3, $count);
        $this->assertFalse($results[$this->student->id]->isEligible());
        $this->assertTrue($results[$other->id]->isEligible());
        $this->assertTrue($engine->evaluate($this->student, $this->next)->isEligible());
    }
}
