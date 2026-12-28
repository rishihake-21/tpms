<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Experience;
use App\Models\JobProposal;
use App\Models\PlacementDrive;
use App\Models\Recruiter;
use App\Models\TrainingBatch;
use App\Models\User;
use App\Services\PlacementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesDriveFixtures;
use Tests\TestCase;

class PlacementWorkflowsTest extends TestCase
{
    use CreatesDriveFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpDrives();
    }

    private function staff(string $role): User
    {
        return User::create(['role' => $role, 'name' => 'Campus Staff', 'email' => uniqid().'@campus.test', 'password' => 'Password1234', 'department_id' => $role === 'hod' ? $this->cse->id : null]);
    }

    public function test_proposals_are_company_scoped_and_cannot_publish_without_approval(): void
    {
        $drive = $this->drive();
        $other = $this->drive();
        $rec = $this->staff('recruiter');
        Recruiter::create(['user_id' => $rec->id, 'company_id' => $drive->company_id, 'is_active' => true, 'active_from' => today(), 'created_by' => $this->tpo->id]);
        $this->actingAs($rec)->get('/recruiter/hiring')->assertOk()->assertDontSee($other->company->name);
        $this->get('/recruiter/hiring?drive='.$other->id)->assertNotFound();
        $payload = ['company_id' => $other->company_id, 'title' => 'Research intern', 'description' => 'Applied engineering',
            'graduation_year' => 2029, 'application_deadline' => now()->addDays(3)->format('Y-m-d\TH:i'), 'employment_type' => 'INTERNSHIP'];
        $this->post('/recruiter/proposals', $payload)->assertSessionHasNoErrors()->assertRedirect();
        $job = JobProposal::firstOrFail();
        $this->assertEquals($drive->company_id, $job->company_id);
        $this->post('/tpo/proposals/'.$job->id, ['decision' => 'Approved'])->assertForbidden();
        $this->actingAs($this->tpo)->get('/tpo/hiring')->assertOk()->assertSee('Research intern');
        $this->post('/tpo/proposals/'.$job->id, ['decision' => 'Approved'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('placement_drives', ['id' => $job->refresh()->drive_id, 'status' => 'DRAFT', 'company_id' => $drive->company_id]);
        $this->post('/tpo/proposals/'.$job->id, ['decision' => 'Approved'])->assertStatus(409);
    }

    public function test_shortlisting_needs_tpo_and_rounds_cannot_cross_drives(): void
    {
        $drive = $this->drive();
        $other = $this->drive();
        $student = $this->makeStudent('AD1');
        $rec = $this->staff('recruiter');
        Recruiter::create(['user_id' => $rec->id, 'company_id' => $drive->company_id, 'is_active' => true, 'active_from' => today(), 'created_by' => $this->tpo->id]);
        $apply = fn ($d) => Application::create(['drive_id' => $d->id, 'student_id' => $student->id, 'stage' => 'APPLIED', 'applied_at' => now(), 'stage_updated_at' => now(), 'data_snapshot' => []]);
        $app = $apply($drive);
        $foreign = $apply($other);
        $this->actingAs($rec)->post('/recruiter/recommend/'.$foreign->id)->assertNotFound();
        $this->post('/recruiter/recommend/'.$app->id)->assertRedirect();
        $this->assertSame('APPLIED', $app->refresh()->stage->value);
        $this->actingAs($this->tpo)->post('/tpo/recommend/'.$app->id, ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('SHORTLISTED', $app->refresh()->stage->value);
        $this->post('/tpo/rounds/'.$drive->id, ['title' => 'System design'])->assertRedirect();
        $id = DB::table('hiring_rounds')->value('id');
        $score = ['score' => 86, 'verdict' => 'Pass', 'notes' => 'Good design'];
        $this->post("/tpo/results/$id/$foreign->id", $score)->assertNotFound();
        $this->post("/tpo/results/$id/$app->id", $score)->assertRedirect();
        $this->get('/tpo/hiring?drive='.$drive->id)->assertOk()->assertSee('Good design');
        $this->actingAs($rec)->get('/recruiter/hiring?drive='.$drive->id)->assertOk()->assertDontSee('Good design');
    }

    public function test_trainer_owns_only_assigned_batch_and_results_are_private(): void
    {
        $alice = $this->makeStudent('AA1');
        $bob = $this->makeStudent('BB1');
        $outsider = $this->makeStudent('CC1', department: $this->mech);
        $trainer = $this->staff('trainer');
        $this->actingAs($this->tpo)->get('/training')->assertOk();
        $this->post('/training', ['title' => 'Placement lab', 'skill' => 'Speaking', 'target' => 80, 'trainer_id' => $trainer->id,
            'graduation_year' => 2029, 'department_id' => $this->cse->id])->assertSessionHasNoErrors()->assertRedirect();
        $batch = TrainingBatch::firstOrFail();
        $this->assertSame(2, $batch->members()->count());
        $url = '/training/'.$batch->id;
        $this->actingAs($this->staff('trainer'))->get($url)->assertNotFound();
        $this->actingAs($outsider->user)->get($url)->assertNotFound();
        $this->actingAs($trainer)->get($url)->assertOk();
        $data = ['title' => 'Practice', 'kind' => 'Mock interview', 'venue' => 'Lab 2', 'starts_at' => now()->subDay()->format('Y-m-d\TH:i')];
        $this->post("$url/sessions", $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->post("$url/sessions", $data)->assertSessionHasErrors('starts_at');
        $session = DB::table('training_sessions')->value('id');
        $save = "$url/sessions/$session/results";
        $this->post($save, ['rows' => [['student_id' => $outsider->id, 'attendance' => 'present']]])->assertNotFound();
        $this->post($save, ['rows' => [['student_id' => $bob->id, 'attendance' => 'absent', 'score' => 0]]])->assertSessionHasErrors('rows');
        $payload = ['rows' => [['student_id' => $alice->id, 'attendance' => 'present', 'score' => 73, 'feedback' => 'Use an example'],
            ['student_id' => $bob->id, 'attendance' => 'absent', 'feedback' => 'Book another slot']]];
        $this->post($save, $payload)->assertSessionHasNoErrors()->assertRedirect();
        $this->get($url)->assertOk()->assertSee('Below target');
        $this->actingAs($alice->user)->get('/training')->assertOk()->assertSee('Placement lab');
        $this->get($url)->assertOk()->assertSee('Use an example')->assertSee('7 pts')->assertDontSee('Book another slot')->assertDontSee('BB1');
        $this->post($save, $payload)->assertForbidden();
    }

    public function test_session_and_proposal_times_are_entered_and_shown_in_campus_time(): void
    {
        $this->travelTo(Carbon::parse('2027-03-01 12:00', 'Asia/Kolkata'));
        $this->makeStudent('AA1');
        $trainer = $this->staff('trainer');
        $this->actingAs($this->tpo)->post('/training', ['title' => 'Lab', 'skill' => 'Aptitude', 'target' => 70, 'trainer_id' => $trainer->id,
            'graduation_year' => 2029, 'department_id' => $this->cse->id])->assertSessionHasNoErrors();
        $url = '/training/'.TrainingBatch::firstOrFail()->id;

        // One hour ago on the campus clock, so attendance is already open.
        $this->actingAs($trainer)->post("$url/sessions", ['title' => 'Test 1', 'kind' => 'Assessment', 'venue' => 'Lab 1', 'starts_at' => '2027-03-01T11:00'])->assertSessionHasNoErrors();
        $this->assertTrue(Carbon::parse(DB::table('training_sessions')->value('starts_at'))->equalTo(Carbon::parse('2027-03-01 05:30', 'UTC')));
        $this->get($url)->assertOk()->assertSee('01 Mar 2027 · 11:00 IST')->assertDontSee('Attendance opens when');

        $drive = $this->drive();
        $rec = $this->staff('recruiter');
        Recruiter::create(['user_id' => $rec->id, 'company_id' => $drive->company_id, 'is_active' => true, 'active_from' => today(), 'created_by' => $this->tpo->id]);
        $payload = ['title' => 'Analyst', 'description' => 'Reporting work', 'graduation_year' => 2029, 'employment_type' => 'FULL_TIME'];
        $this->actingAs($rec)->post('/recruiter/proposals', $payload + ['application_deadline' => '2027-03-01T11:59'])->assertSessionHasErrors('application_deadline');
        $this->post('/recruiter/proposals', $payload + ['application_deadline' => '2027-03-10T17:00'])->assertSessionHasNoErrors();
        $this->get('/recruiter/hiring')->assertOk()->assertSee('10 Mar 2027, 17:00 IST');
        $job = JobProposal::firstOrFail();
        $this->actingAs($this->tpo)->post('/tpo/proposals/'.$job->id, ['decision' => 'Approved'])->assertSessionHasNoErrors();
        $deadline = PlacementDrive::findOrFail($job->refresh()->drive_id)->application_deadline;
        $this->assertTrue($deadline->equalTo(Carbon::parse('2027-03-10 11:30', 'UTC')));
    }

    public function test_department_head_uses_own_department_and_cannot_train(): void
    {
        $this->makeStudent('AA1');
        $this->actingAs($this->staff('hod'))->get('/hod/dashboard?department_id='.$this->mech->id)
            ->assertOk()->assertSee($this->cse->name)->assertDontSee($this->mech->name);
        $this->get('/training')->assertForbidden();
        $this->get('/tpo/hiring')->assertForbidden();
    }

    public function test_offers_are_private_and_acceptance_is_not_verification(): void
    {
        $student = $this->makeStudent('ST1');
        $other = $this->makeStudent('ST2');
        $drive = $this->drive();
        $service = app(PlacementService::class);
        $offer = $service->createManual($this->tpo, ['student_id' => $student->id, 'company_id' => $drive->company_id, 'role_title' => 'Analyst', 'status' => 'OFFERED', 'ctc_lpa' => 8]);
        $url = '/career/offers/'.$offer->id;
        $payload = ['decision' => 'accept', 'confirm' => 'yes', 'version' => $offer->refresh()->decisionVersion()];
        $this->actingAs($other->user)->post($url, $payload)->assertNotFound();
        $this->actingAs($student->user)->get('/career')->assertOk()->assertSee('Analyst');
        $this->post($url, $payload)->assertRedirect();
        $this->assertNotNull($offer->refresh()->accepted_at);
        $this->assertSame('OFFERED', $offer->status->value);
        $this->post($url, $payload)->assertStatus(409);
        $service->update($this->tpo, $offer, ['ctc_lpa' => 9]);
        $this->assertNull($offer->refresh()->accepted_at);
        $this->post($url, $payload)->assertStatus(409);
        $this->post($url, ['decision' => 'decline', 'version' => $offer->decisionVersion(), 'confirm' => 'yes'])->assertRedirect();
        $this->assertSame('DECLINED', $offer->refresh()->status->value);
    }

    public function test_survey_export_and_internship_review_are_restricted(): void
    {
        $student = $this->makeStudent('ST1');
        $other = $this->makeStudent('ST2');
        $intern = Experience::create(['type' => 'INTERNSHIP', 'student_id' => $student->id, 'organization' => 'Test Lab', 'role_title' => 'Intern', 'start_date' => today(), 'is_ongoing' => true, 'status' => 'SELF_DECLARED']);
        $url = '/career/internships/'.$intern->id;
        $data = ['progress' => 'Reviewed lab results'];
        $this->actingAs($other->user)->post($url, $data)->assertNotFound();
        $this->actingAs($student->user)->post($url, $data)->assertRedirect();
        $this->post('/career/outcome', ['destination' => 'Higher education', 'organization' => '=Test'])->assertRedirect();
        $this->get('/career/outcomes.csv')->assertForbidden();
        $this->actingAs($this->tpo)->get('/career?year=2029')->assertOk()->assertSee('Reviewed lab results')->assertSee('Higher education');
        $this->assertStringContainsString("'=Test", $this->get('/career/outcomes.csv?year=2029')->assertOk()->streamedContent());
        $id = DB::table('internship_updates')->value('id');
        $this->post('/career/reviews/'.$id, ['feedback' => 'Good progress'])->assertRedirect();
        $this->actingAs($student->user)->get('/career')->assertOk()->assertSee('Good progress');
        $this->actingAs($other->user)->get('/career')->assertDontSee('Good progress');
    }

    public function test_follow_up_is_completed_by_its_owner_only(): void
    {
        $drive = $this->drive();
        $this->actingAs($this->tpo)->post('/tpo/contacts', ['company_id' => $drive->company_id, 'summary' => 'Confirm training dates', 'follow_up' => today()->toDateString()])->assertRedirect();
        $this->get('/tpo/contacts')->assertOk()->assertSee('Confirm training dates');
        $url = '/tpo/contacts/'.DB::table('company_interactions')->value('id');
        $this->actingAs($this->staff('tpo'))->post($url)->assertNotFound();
        $this->actingAs($this->tpo)->post($url)->assertRedirect();
        $this->get('/tpo/contacts')->assertSee('Completed');
    }

    public function test_provisioning_and_role_sign_in(): void
    {
        $this->artisan('tpms:staff trainer coach@campus.test Coach')->expectsQuestion('Initial password', 'NewPassword123')->assertSuccessful();
        $this->post('/login', ['role' => 'trainer', 'email' => 'coach@campus.test', 'password' => 'NewPassword123'])->assertRedirect(route('training'));
        $this->get('/training')->assertOk();
        $this->get('/career')->assertForbidden();
    }
}
