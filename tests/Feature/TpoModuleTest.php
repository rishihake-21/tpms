<?php

namespace Tests\Feature;

use App\Enums\AcademicLevel;
use App\Enums\AdmissionType;
use App\Enums\Role;
use App\Jobs\NotifyEligibleStudents;
use App\Models\AcademicRecord;
use App\Models\Application;
use App\Models\Company;
use App\Models\Document;
use App\Models\Division;
use App\Models\DriveEligibility;
use App\Models\Placement;
use App\Models\PlacementDrive;
use App\Models\Student;
use App\Models\User;
use App\Services\EligibilityEngine;
use App\Services\ProfileCompletenessService;
use App\Support\EligibilityResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Support\CreatesTpmsFixtures;
use Tests\TestCase;

/** Needs the student + coordinator overlays and TpoServiceProvider registered, on PostgreSQL. */
class TpoModuleTest extends TestCase
{
    use CreatesTpmsFixtures, RefreshDatabase;

    private User $tpo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTpms();
        $this->tpo = User::create(['name' => 'TPO', 'email' => 'tpo@college.test', 'password' => 'Password123', 'role' => Role::TPO, 'is_active' => true]);
    }

    // ---- fixtures ---------------------------------------------------------------------------------

    private function verified(Student $s, string $level, ?int $semester, array $values): AcademicRecord
    {
        $doc = Document::create([
            'uuid' => (string) Str::uuid(), 'student_id' => $s->id, 'document_type' => AcademicLevel::from($level)->documentType()->value,
            'version' => 1, 'disk' => 'tpms_test', 'path' => 't/' . Str::uuid() . '.pdf', 'original_name' => 'm.pdf',
            'mime_type' => 'application/pdf', 'size_bytes' => 10, 'sha256' => str_repeat('a', 64), 'status' => 'APPROVED',
            'uploaded_by' => $s->user_id, 'reviewed_by' => $this->tpo->id, 'reviewed_at' => now(),
        ]);

        return AcademicRecord::create(array_merge([
            'student_id' => $s->id, 'level' => $level, 'semester' => $semester, 'status' => 'VERIFIED', 'version' => 1,
            'document_id' => $doc->id, 'reviewed_by' => $this->tpo->id, 'reviewed_at' => now(), 'locked_at' => now(),
        ], $values));
    }

    /** Everything a student needs for can_apply: identity, approved resume, all required academics verified. */
    private function makeReady(Student $s, float $sgpa = 8.0, int $activeBacklogs = 0, float $percentage = 80): Student
    {
        $s->forceFill(['identity_confirmed_at' => now(), 'date_of_birth' => '2005-01-01'])->save();
        Document::create([
            'uuid' => (string) Str::uuid(), 'student_id' => $s->id, 'document_type' => 'RESUME', 'version' => 1, 'disk' => 'tpms_test',
            'path' => 'r/' . Str::uuid() . '.pdf', 'original_name' => 'cv.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 10,
            'sha256' => str_repeat('b', 64), 'status' => 'APPROVED', 'is_primary' => true, 'uploaded_by' => $s->user_id,
            'reviewed_by' => $this->tpo->id, 'reviewed_at' => now(),
        ]);

        foreach ($s->requiredAcademicKeys() as [$level, $semester]) {
            $values = $level === AcademicLevel::DEGREE_SEM
                ? ['sgpa' => $sgpa, 'cgpa' => $sgpa, 'backlogs_in_term' => 0, 'active_backlogs_after_term' => $activeBacklogs]
                : ['percentage' => $percentage];
            $this->verified($s, $level->value, $semester, $values);
        }

        return $s->fresh();
    }

    /** Creates a PUBLISHED drive directly (not through the API). */
    private function drive(array $eligibility = ['min_cgpa' => 7, 'max_active_backlogs' => 0], array $override = [], ?array $branches = null): PlacementDrive
    {
        $company = Company::create(['name' => 'Acme ' . uniqid(), 'created_by' => $this->tpo->id]);
        $drive = PlacementDrive::create(array_merge([
            'company_id' => $company->id, 'title' => 'Software Engineer', 'graduation_year' => 2029, 'ctc_lpa' => 6,
            'status' => 'PUBLISHED', 'published_at' => now(), 'application_deadline' => now()->addWeek(), 'created_by' => $this->tpo->id,
        ], $override));
        DriveEligibility::create(['drive_id' => $drive->id] + $eligibility);
        $drive->branches()->attach(collect($branches ?? [$this->cseBranch])->pluck('id')->all());

        return $drive;
    }

    private function engine(): EligibilityEngine
    {
        return app(EligibilityEngine::class);
    }

    // ---- companies and drive lifecycle --------------------------------------------------------------

    public function test_company_names_are_unique_case_insensitively_and_drive_lifecycle_locks_criteria(): void
    {
        Sanctum::actingAs($this->tpo);

        $companyId = $this->postJson('/api/tpo/companies', ['name' => 'Juspay'])->assertCreated()->json('data.id');
        $this->postJson('/api/tpo/companies', ['name' => 'JUSPAY'])->assertStatus(422);

        $payload = [
            'company_id' => $companyId, 'title' => 'Backend Engineer', 'graduation_year' => 2029, 'ctc_lpa' => 12, 'ctc_max_lpa' => 18,
            'application_deadline' => now()->addWeek()->toDateTimeString(),
            'eligibility' => ['min_cgpa' => 7.5, 'max_active_backlogs' => 0],
            'additional_requirements' => 'Must be willing to relocate.',
        ];

        // a draft without target branches cannot be published
        $noBranches = $this->postJson('/api/tpo/drives', $payload)->assertCreated()->assertJsonPath('data.status', 'DRAFT')->json('data.id');
        $this->postJson("/api/tpo/drives/$noBranches/publish")->assertStatus(422);

        $id = $this->postJson('/api/tpo/drives', $payload + ['branch_ids' => [$this->cseBranch->id]])->assertCreated()->json('data.id');
        $this->patchJson("/api/tpo/drives/$id", ['eligibility' => ['min_cgpa' => 6]])->assertOk(); // draft: free to edit

        $this->postJson("/api/tpo/drives/$id/publish")->assertOk()->assertJsonPath('data.status', 'PUBLISHED');
        $this->patchJson("/api/tpo/drives/$id", ['eligibility' => ['min_cgpa' => 5]])->assertStatus(422);            // criteria locked
        $this->patchJson("/api/tpo/drives/$id", ['title' => 'Other'])->assertStatus(422);
        $this->patchJson("/api/tpo/drives/$id", ['application_deadline' => now()->addDays(10)->toDateTimeString()])->assertOk();
        $this->deleteJson("/api/tpo/drives/$id")->assertStatus(409);                                                  // published drives are cancelled, not deleted

        $this->postJson("/api/tpo/drives/$id/cancel", ['reason' => 'Company postponed hiring'])->assertOk()->assertJsonPath('data.status', 'CANCELLED');
        $this->deleteJson("/api/tpo/drives/$noBranches")->assertNoContent();                                           // never-published draft
    }

    public function test_publishing_notifies_eligible_and_pending_students_only(): void
    {
        $eligible = $this->makeReady($this->makeStudent('E1'));
        $pending = $this->makeStudent('P1');
        $ineligible = $this->makeReady($this->makeStudent('N1'), sgpa: 5.0);
        $drive = $this->drive();

        (new NotifyEligibleStudents($drive->id))->handle($this->engine());

        $this->assertSame(1, $eligible->user->notifications()->count());
        $this->assertSame(1, $pending->user->notifications()->count());
        $this->assertSame(0, $ineligible->user->notifications()->count());
    }

    // ---- eligibility engine ----------------------------------------------------------------------------

    public function test_engine_uses_verified_data_and_explains_every_outcome(): void
    {
        $drive = $this->drive(['min_cgpa' => 7, 'max_active_backlogs' => 0]);

        $good = $this->makeReady($this->makeStudent('A1'));
        $lowCgpa = $this->makeReady($this->makeStudent('A2'), sgpa: 6.5);
        $backlog = $this->makeReady($this->makeStudent('A3'), sgpa: 8, activeBacklogs: 1);
        $unverified = $this->makeStudent('A4');
        $optedOut = $this->makeReady($this->makeStudent('A5'));
        $optedOut->forceFill(['opted_out_of_placement' => true, 'opt_out_reason' => 'Higher studies'])->save();
        $otherBranch = $this->makeReady($this->makeStudent('M1', AdmissionType::REGULAR, 3, $this->mech));

        $this->assertSame(EligibilityResult::ELIGIBLE, $this->engine()->evaluate($good, $drive)->status);

        $r = $this->engine()->evaluate($lowCgpa, $drive);
        $this->assertSame(EligibilityResult::NOT_ELIGIBLE, $r->status);
        $this->assertContains('min_cgpa', $r->failedCriteria());
        $this->assertNotEmpty($r->reasons());

        $this->assertContains('max_active_backlogs', $this->engine()->evaluate($backlog, $drive)->failedCriteria());
        $this->assertSame(EligibilityResult::PENDING, $this->engine()->evaluate($unverified, $drive)->status); // nothing verified yet
        $this->assertContains('placement_opt_out', $this->engine()->evaluate($optedOut, $drive)->failedCriteria());
        $this->assertContains('department', $this->engine()->evaluate($otherBranch, $drive)->failedCriteria());

        // bulk evaluation agrees with single evaluation
        $bulk = $this->engine()->evaluateMany(collect([$good, $lowCgpa, $unverified]), $drive);
        $this->assertSame(EligibilityResult::ELIGIBLE, $bulk[$good->id]->status);
        $this->assertSame(EligibilityResult::NOT_ELIGIBLE, $bulk[$lowCgpa->id]->status);
        $this->assertSame(EligibilityResult::PENDING, $bulk[$unverified->id]->status);
    }

    public function test_department_target_includes_students_across_all_divisions(): void
    {
        $divisionB = Division::create([
            'department_id' => $this->cse->id,
            'name' => 'SY CSE-B',
            'code' => 'SYCSE-B',
            'is_active' => true,
        ]);

        $studentA = $this->makeReady($this->makeStudent('DIV-A'));
        $studentB = $this->makeReady($this->makeStudent('DIV-B'));
        $studentB->forceFill(['division_id' => $divisionB->id])->save();
        \App\Models\MasterListEntry::query()->whereKey($studentB->master_list_id)->update(['division_id' => $divisionB->id]);

        $drive = $this->drive(['min_cgpa' => 7]);
        $drive->departments()->sync([$this->cse->id]);

        $candidateIds = $this->engine()->candidateQuery($drive)->pluck('id')->all();
        $this->assertContains($studentA->id, $candidateIds);
        $this->assertContains($studentB->id, $candidateIds);
        $this->assertSame(EligibilityResult::ELIGIBLE, $this->engine()->evaluate($studentA, $drive)->status);
        $this->assertSame(EligibilityResult::ELIGIBLE, $this->engine()->evaluate($studentB, $drive)->status);
    }

    public function test_engine_handles_lateral_entry_diploma_and_placed_students(): void
    {
        $lateral = $this->makeReady($this->makeStudent('L1', AdmissionType::LATERAL, 3), percentage: 80);

        $accepts = $this->drive(['min_twelfth_percentage' => 75, 'diploma_counts_as_twelfth' => true]);
        $strict = $this->drive(['min_twelfth_percentage' => 75, 'diploma_counts_as_twelfth' => false]);
        $diplomaOnly = $this->drive(['min_diploma_percentage' => 85]);

        $this->assertSame(EligibilityResult::ELIGIBLE, $this->engine()->evaluate($lateral, $accepts)->status);
        $this->assertContains('min_twelfth_percentage', $this->engine()->evaluate($lateral, $strict)->failedCriteria());
        $this->assertContains('min_diploma_percentage', $this->engine()->evaluate($lateral, $diplomaOnly)->failedCriteria());

        // a diploma criterion does not apply to a regular student
        $regular = $this->makeReady($this->makeStudent('R1'));
        $check = collect($this->engine()->evaluate($regular, $diplomaOnly)->checks)->firstWhere('criterion', 'min_diploma_percentage');
        $this->assertSame('NA', $check['result']);

        // already-placed students are blocked unless the drive allows them
        Placement::create(['student_id' => $regular->id, 'company_id' => $accepts->company_id, 'role_title' => 'SDE', 'status' => 'PLACED', 'verified_by' => $this->tpo->id, 'verified_at' => now()]);
        $this->assertContains('already_placed', $this->engine()->evaluate($regular, $accepts)->failedCriteria());
        $accepts->forceFill(['allow_placed_students' => true])->save();
        $this->assertSame(EligibilityResult::ELIGIBLE, $this->engine()->evaluate($regular->fresh(), $accepts->fresh())->status);
    }

    public function test_tpo_can_list_eligible_students_and_see_a_summary(): void
    {
        $drive = $this->drive(['min_cgpa' => 7]);
        $this->makeReady($this->makeStudent('A1'));
        $this->makeReady($this->makeStudent('A2'), sgpa: 6);
        $this->makeStudent('A3');
        $this->makeReady($this->makeStudent('M1', AdmissionType::REGULAR, 3, $this->mech)); // not a candidate (other branch)

        Sanctum::actingAs($this->tpo);
        $this->getJson("/api/tpo/drives/{$drive->id}/eligible-students")->assertOk()->assertJsonCount(3, 'data');

        $eligible = $this->getJson("/api/tpo/drives/{$drive->id}/eligible-students?status=ELIGIBLE")->assertOk()->json('data');
        $this->assertSame(['A1'], array_column($eligible, 'university_id'));

        $summary = $this->getJson("/api/tpo/drives/{$drive->id}/eligibility-summary")->assertOk()->json('data');
        $this->assertSame(3, $summary['candidates']);
        $this->assertSame(1, $summary['eligible']);
        $this->assertSame(1, $summary['verification_pending']);
        $this->assertSame(1, $summary['not_eligible']);
        $this->assertSame(1, $summary['failed_criteria']['min_cgpa']);
    }

    // ---- student applications ------------------------------------------------------------------------------

    public function test_student_applies_once_with_a_frozen_snapshot_and_can_withdraw(): void
    {
        $student = $this->makeReady($this->makeStudent('A1'));
        $drive = $this->drive();

        Sanctum::actingAs($student->user);
        $this->getJson('/api/student/drives')->assertOk()->assertJsonPath('data.0.can_apply', true);
        $id = $this->postJson("/api/student/drives/{$drive->id}/apply")->assertCreated()->assertJsonPath('data.stage', 'APPLIED')->json('data.id');
        $this->postJson("/api/student/drives/{$drive->id}/apply")->assertStatus(409);

        $application = Application::findOrFail($id);
        $this->assertEquals(8, $application->data_snapshot['verified_academics']['cgpa']);
        $this->assertSame('ELIGIBLE', $application->data_snapshot['eligibility']['status']);

        $this->postJson("/api/student/applications/$id/withdraw")->assertOk()->assertJsonPath('data.stage', 'WITHDRAWN');
        $this->getJson('/api/student/applications')->assertOk()->assertJsonPath('data.0.stage', 'WITHDRAWN');
    }

    public function test_ineligible_unready_and_late_students_cannot_apply(): void
    {
        $drive = $this->drive();

        $low = $this->makeReady($this->makeStudent('A1'), sgpa: 6);
        Sanctum::actingAs($low->user);
        $this->postJson("/api/student/drives/{$drive->id}/apply")->assertStatus(422);
        $this->getJson('/api/student/drives')->assertOk()->assertJsonCount(0, 'data');                       // default: eligible only
        $this->getJson('/api/student/drives?scope=all')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.eligibility.status', 'NOT_ELIGIBLE');

        // eligible on marks, but no approved resume -> profile is not ready
        $noResume = $this->makeReady($this->makeStudent('A2'));
        Document::query()->where('student_id', $noResume->id)->where('document_type', 'RESUME')->update(['status' => 'PENDING']);
        Sanctum::actingAs($noResume->user);
        $this->postJson("/api/student/drives/{$drive->id}/apply")->assertStatus(422)->assertJsonValidationErrors('profile');

        $late = $this->makeReady($this->makeStudent('A3'));
        $drive->forceFill(['application_deadline' => now()->subMinute()])->save();
        Sanctum::actingAs($late->user);
        $this->postJson("/api/student/drives/{$drive->id}/apply")->assertStatus(409);
    }

    public function test_student_drive_api_returns_the_students_own_eligibility_result(): void
    {
        $student = $this->makeReady($this->makeStudent('A1'));
        $drive = $this->drive();

        Sanctum::actingAs($student->user);
        $this->getJson("/api/student/drives/{$drive->id}")->assertOk()
            ->assertJsonPath('data.eligibility.status', 'ELIGIBLE')
            ->assertJsonPath('data.criteria.min_cgpa', '7.00');

        $low = $this->makeReady($this->makeStudent('A2'), sgpa: 6);
        Sanctum::actingAs($low->user);
        $this->getJson("/api/student/drives/{$drive->id}")->assertOk()
            ->assertJsonPath('data.eligibility.status', 'NOT_ELIGIBLE')
            ->assertJsonPath('data.eligibility.checks.4.result', 'FAIL');
    }

    // ---- recruitment stages ---------------------------------------------------------------------------------

    public function test_stage_changes_follow_the_rules_and_bulk_updates_are_all_or_nothing(): void
    {
        $drive = $this->drive();
        $apps = collect(['A1', 'A2', 'A3'])->map(function ($id) use ($drive) {
            $s = $this->makeReady($this->makeStudent($id));
            Sanctum::actingAs($s->user);
            $this->postJson("/api/student/drives/{$drive->id}/apply")->assertCreated();

            return Application::where('student_id', $s->id)->firstOrFail();
        });

        Sanctum::actingAs($this->tpo);
        $a = $apps[0]->id;
        $this->postJson("/api/tpo/applications/$a/stage", ['stage' => 'TECHNICAL'])->assertStatus(422);                 // skips SHORTLISTED
        $this->postJson("/api/tpo/applications/$a/stage", ['stage' => 'OFFER_RECEIVED'])->assertStatus(422);            // placement endpoints only
        $this->postJson("/api/tpo/applications/$a/stage", ['stage' => 'SHORTLISTED', 'remarks' => 'Cleared screening'])->assertOk()->assertJsonPath('data.stage', 'SHORTLISTED');
        $this->postJson("/api/tpo/applications/$a/stage", ['stage' => 'APPLIED', 'force' => true])->assertStatus(422);   // correction needs remarks
        $this->postJson("/api/tpo/applications/$a/stage", ['stage' => 'APPLIED', 'force' => true, 'remarks' => 'Shortlisted by mistake'])->assertOk();

        $this->assertSame(['APPLIED', 'SHORTLISTED', 'APPLIED'], Application::findOrFail($a)->history->pluck('to_stage')->all());

        // bulk: one application is REJECTED (terminal) -> nothing changes
        $this->postJson("/api/tpo/applications/{$apps[2]->id}/stage", ['stage' => 'REJECTED'])->assertOk();
        $ids = $apps->pluck('id')->all();
        $this->postJson("/api/tpo/drives/{$drive->id}/applications/bulk-stage", ['application_ids' => $ids, 'stage' => 'SHORTLISTED'])->assertStatus(422);
        $this->assertSame('APPLIED', Application::findOrFail($apps[1]->id)->stage->value);

        $this->postJson("/api/tpo/drives/{$drive->id}/applications/bulk-stage", ['application_ids' => [$apps[0]->id, $apps[1]->id], 'stage' => 'SHORTLISTED'])
            ->assertOk()->assertJsonPath('updated', 2);

        // the student was told
        $this->assertGreaterThan(0, $apps[1]->student->user->notifications()->count());
    }

    // ---- offers and official placements ----------------------------------------------------------------------

    public function test_offer_then_verification_makes_a_placement_official_and_blocks_further_applications(): void
    {
        $student = $this->makeReady($this->makeStudent('A1'));
        $drive = $this->drive();
        $other = $this->drive();

        Sanctum::actingAs($student->user);
        $appId = $this->postJson("/api/student/drives/{$drive->id}/apply")->assertCreated()->json('data.id');

        Sanctum::actingAs($this->tpo);
        $this->postJson("/api/tpo/applications/$appId/offer")->assertStatus(409);                                  // not SELECTED yet
        $this->postJson("/api/tpo/applications/$appId/stage", ['stage' => 'SHORTLISTED'])->assertOk();
        $this->postJson("/api/tpo/applications/$appId/stage", ['stage' => 'SELECTED'])->assertOk();

        $placementId = $this->postJson("/api/tpo/applications/$appId/offer", ['ctc_lpa' => 7.5])->assertCreated()
            ->assertJsonPath('data.status', 'OFFERED')->json('data.id');
        $this->assertSame('OFFER_RECEIVED', Application::findOrFail($appId)->stage->value);

        Sanctum::actingAs($this->makeCoordinator());
        $this->assertSame(0, $this->getJson('/api/coordinator/dashboard')->json('data.placements.placed_students'));    // offer is not yet official

        Sanctum::actingAs($this->tpo);
        $this->postJson("/api/tpo/placements/$placementId/verify")->assertOk()->assertJsonPath('data.status', 'PLACED');
        $this->assertSame('PLACED', Application::findOrFail($appId)->stage->value);
        $this->postJson("/api/tpo/drives/{$drive->id}/cancel", ['reason' => 'Company postponed hiring'])->assertStatus(409);
        $this->assertSame('PUBLISHED', $drive->fresh()->status->value);
        $this->patchJson("/api/tpo/placements/$placementId", ['ctc_lpa' => 99])->assertStatus(422);               // verified record is frozen
        $this->patchJson("/api/tpo/placements/$placementId", ['joining_date' => now()->addMonths(3)->toDateString()])->assertOk();

        Sanctum::actingAs($this->makeCoordinator());
        $this->assertSame(1, $this->getJson('/api/coordinator/dashboard')->json('data.placements.placed_students'));

        Sanctum::actingAs($student->user);
        $this->getJson('/api/student/placements')->assertOk()->assertJsonPath('data.0.is_official', true);
        $this->postJson("/api/student/drives/{$other->id}/apply")->assertStatus(422);                              // already placed
    }

    public function test_declined_offer_rejects_the_application_and_manual_placements_are_verified_immediately(): void
    {
        $student = $this->makeReady($this->makeStudent('A1'));
        $drive = $this->drive();

        Sanctum::actingAs($student->user);
        $appId = $this->postJson("/api/student/drives/{$drive->id}/apply")->json('data.id');

        Sanctum::actingAs($this->tpo);
        $this->postJson("/api/tpo/applications/$appId/stage", ['stage' => 'SHORTLISTED']);
        $this->postJson("/api/tpo/applications/$appId/stage", ['stage' => 'SELECTED']);
        $placementId = $this->postJson("/api/tpo/applications/$appId/offer")->json('data.id');
        $this->postJson("/api/tpo/placements/$placementId/decline", ['remarks' => 'Student chose another offer'])->assertOk()->assertJsonPath('data.status', 'DECLINED');
        $this->assertSame('REJECTED', Application::findOrFail($appId)->stage->value);

        // off-campus offer, no application
        $this->postJson('/api/tpo/placements', [
            'student_id' => $student->id, 'company_id' => $drive->company_id, 'role_title' => 'Developer',
            'ctc_lpa' => 9, 'offer_date' => now()->toDateString(),
        ])->assertCreated()->assertJsonPath('data.status', 'PLACED');
    }

    // ---- access control and statistics ------------------------------------------------------------------------

    public function test_only_the_tpo_reaches_tpo_endpoints_and_students_only_touch_their_own_applications(): void
    {
        $student = $this->makeReady($this->makeStudent('A1'));
        $other = $this->makeReady($this->makeStudent('A2'));
        $drive = $this->drive();

        Sanctum::actingAs($this->makeCoordinator());
        $this->getJson('/api/tpo/drives')->assertForbidden();
        $this->postJson('/api/tpo/companies', ['name' => 'X'])->assertForbidden();

        Sanctum::actingAs($student->user);
        $this->getJson('/api/tpo/dashboard')->assertForbidden();
        $this->postJson("/api/student/drives/{$drive->id}/apply")->assertCreated();

        Sanctum::actingAs($other->user);
        $mine = Application::where('student_id', $student->id)->firstOrFail();
        $this->postJson("/api/student/applications/{$mine->id}/withdraw")->assertNotFound();
    }

    public function test_tpo_dashboard_and_company_report_count_only_verified_placements(): void
    {
        $placed = $this->makeStudent('A1');
        $offered = $this->makeStudent('A2');
        $this->makeStudent('A3');
        $drive = $this->drive();

        Placement::create(['student_id' => $placed->id, 'company_id' => $drive->company_id, 'role_title' => 'SDE', 'ctc_lpa' => 8, 'status' => 'PLACED', 'verified_by' => $this->tpo->id, 'verified_at' => now()]);
        Placement::create(['student_id' => $offered->id, 'company_id' => $drive->company_id, 'role_title' => 'SDE', 'ctc_lpa' => 20, 'status' => 'OFFERED']);

        Sanctum::actingAs($this->tpo);
        $data = $this->getJson('/api/tpo/dashboard')->assertOk()->json('data');
        $this->assertSame(3, $data['students']['total']);
        $this->assertSame(1, $data['placements']['placed_students']);
        $this->assertSame(1, $data['placements']['open_offers']);
        $this->assertEquals(8, $data['placements']['highest_ctc_lpa']);            // the unverified 20 LPA offer does not count
        $this->assertEquals(33.33, $data['placements']['placement_percentage']);

        $companies = $this->getJson('/api/tpo/reports/companies')->assertOk()->json('data');
        $this->assertSame(1, $companies[0]['students_placed']);

        $departments = $this->getJson('/api/tpo/reports/departments')->assertOk()->json('data');
        $this->assertSame(1, $departments[0]['placed']);

        $csv = $this->get('/api/tpo/reports/placements.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('A1', $csv);
    }

    public function test_dashboard_backlog_and_company_report_follow_the_batch_filter(): void
    {
        $a = $this->makeStudent('B1');                                   // batch 2029 (fixture default)
        $b = $this->makeStudent('B2');
        $b->forceFill(['graduation_year' => 2030])->save();

        // one record waiting for a coordinator in each batch
        foreach ([$a, $b] as $s) {
            $record = $this->verified($s, AcademicLevel::DIPLOMA->value, null, ['percentage' => 80]);
            DB::table('academic_records')->where('id', $record->id)->update(['status' => 'PENDING', 'reviewed_by' => null, 'reviewed_at' => null, 'locked_at' => null]);
        }

        // an off-campus placement: the company has no drive in batch 2029
        $company = Company::create(['name' => 'Offcampus Ltd', 'created_by' => $this->tpo->id]);
        Placement::create(['student_id' => $a->id, 'company_id' => $company->id, 'role_title' => 'Analyst', 'ctc_lpa' => 9, 'status' => 'PLACED', 'verified_by' => $this->tpo->id, 'verified_at' => now()]);

        Sanctum::actingAs($this->tpo);

        $all = $this->getJson('/api/tpo/dashboard')->assertOk()->json('data');
        $this->assertSame(2, $all['verification_backlog']['academic_records']);

        $batch = $this->getJson('/api/tpo/dashboard?graduation_year=2029')->assertOk()->json('data');
        $this->assertSame(1, $batch['verification_backlog']['academic_records']);
        $this->assertSame(1, $batch['placements']['placed_students']);

        $none = $this->getJson('/api/tpo/dashboard?graduation_year=2031')->assertOk()->json('data');
        $this->assertSame(0, $none['verification_backlog']['academic_records']);

        // the company rows add up to the placed total, even for a company without a drive
        $rows = collect($this->getJson('/api/tpo/reports/companies?graduation_year=2029')->assertOk()->json('data'));
        $this->assertSame($batch['placements']['placed_students'], $rows->sum('students_placed'));
        $row = $rows->firstWhere('company', 'Offcampus Ltd');
        $this->assertSame(1, $row['students_placed']);
        $this->assertSame(0, $row['drives']);
    }

    public function test_application_list_can_be_filtered_by_the_students_batch(): void
    {
        $in2029 = $this->makeStudent('C1');
        $in2030 = $this->makeStudent('C2');
        $in2030->forceFill(['graduation_year' => 2030])->save();
        $drive = $this->drive();

        foreach ([$in2029, $in2030] as $s) {
            Application::create(['drive_id' => $drive->id, 'student_id' => $s->id, 'stage' => 'APPLIED', 'applied_at' => now(), 'stage_updated_at' => now(), 'data_snapshot' => []]);
        }

        Sanctum::actingAs($this->tpo);
        $this->assertSame(2, $this->getJson('/api/tpo/applications')->assertOk()->json('total'));
        $this->assertSame(1, $this->getJson('/api/tpo/applications?graduation_year=2029')->assertOk()->json('total'));
        $this->assertSame(0, $this->getJson('/api/tpo/applications?graduation_year=2031')->assertOk()->json('total'));
    }

    public function test_database_refuses_an_unverified_placed_record(): void
    {
        $student = $this->makeStudent('A1');
        $drive = $this->drive();

        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::transaction(fn () => Placement::create(['student_id' => $student->id, 'company_id' => $drive->company_id, 'role_title' => 'SDE', 'status' => 'PLACED']));
    }

    public function test_drive_application_deadline_is_parsed_in_tpms_timezone_and_stored_as_utc(): void
    {
        Sanctum::actingAs($this->tpo);
        $futureDate = now()->addMonth()->toDateString();

        $companyId = $this->postJson('/api/tpo/companies', ['name' => 'Timezone Corp'])->assertCreated()->json('data.id');
        $driveId = $this->postJson('/api/tpo/drives', [
            'company_id' => $companyId,
            'title' => 'Platform Engineer',
            'graduation_year' => 2029,
            'application_deadline' => $futureDate . ' 17:00:00',
            'branch_ids' => [$this->cseBranch->id],
        ])->assertCreated()->json('data.id');

        $drive = PlacementDrive::query()->findOrFail($driveId);
        $this->assertSame($futureDate . ' 11:30:00', $drive->application_deadline->utc()->format('Y-m-d H:i:s'));

        // Re-saving the same India-local deadline does not shift it by another 5.5 hours.
        $this->patchJson("/api/tpo/drives/{$driveId}", [
            'application_deadline' => $futureDate . ' 17:00:00',
        ])->assertOk();
        $this->assertSame($futureDate . ' 11:30:00', $drive->fresh()->application_deadline->utc()->format('Y-m-d H:i:s'));

        // Explicit UTC ISO strings remain unchanged instead of being double-shifted.
        $this->patchJson("/api/tpo/drives/{$driveId}", [
            'application_deadline' => $futureDate . 'T11:30:00Z',
        ])->assertOk();
        $this->assertSame($futureDate . ' 11:30:00', $drive->fresh()->application_deadline->utc()->format('Y-m-d H:i:s'));
    }

    public function test_result_grace_period_prevents_semester_rollover_from_blocking_applications(): void
    {
        $tz = config('tpms.timezone', 'Asia/Kolkata');
        $completeness = app(ProfileCompletenessService::class);

        try {
            config(['tpms.result_grace_until' => null]);

            // Student completes all requirements through semester 4 while in semester 5, then rolls up to semester 6.
            $student = $this->makeReady($this->makeStudent('ROLL1', AdmissionType::REGULAR, 5), sgpa: 8.2, activeBacklogs: 0);
            $student->forceFill(['current_semester' => 6])->save();
            $student = $student->fresh();
            $drive = $this->drive(['min_cgpa' => 7.0, 'max_active_backlogs' => 0]);

            // Without a grace period, missing Semester 5 immediately blocks eligibility and applications.
            $this->assertFalse($completeness->summarize($student)['can_apply']);
            $this->assertSame(EligibilityResult::PENDING, $this->engine()->evaluate($student, $drive)->status);

            // During the grace period, Semester 5 is not yet required (though still uploadable), so the student can apply.
            config(['tpms.result_grace_until' => now($tz)->addDays(7)->toDateString()]);
            $this->assertTrue(Student::inResultGracePeriod());
            $this->assertTrue($student->allowsAcademicKey(AcademicLevel::DEGREE_SEM, 5));
            $this->assertTrue($completeness->summarize($student)['can_apply']);
            $this->assertSame(EligibilityResult::ELIGIBLE, $this->engine()->evaluate($student, $drive)->status);

            Sanctum::actingAs($student->user);
            $this->postJson("/api/student/drives/{$drive->id}/apply")->assertCreated();

            // Once the grace date has passed, Semester 5 becomes required again.
            config(['tpms.result_grace_until' => now($tz)->subDay()->toDateString()]);
            $this->assertFalse(Student::inResultGracePeriod());
            $this->assertFalse($completeness->summarize($student)['can_apply']);
            $this->assertSame(EligibilityResult::PENDING, $this->engine()->evaluate($student, $drive)->status);
        } finally {
            config(['tpms.result_grace_until' => null]);
        }
    }
}
