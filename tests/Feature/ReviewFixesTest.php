<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Experience;
use App\Models\JobProposal;
use App\Models\Recruiter;
use App\Models\TrainingBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesDriveFixtures;
use Tests\TestCase;

class ReviewFixesTest extends TestCase
{
    use CreatesDriveFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpDrives();
    }

    private function staff(string $role): User
    {
        return User::create(['role' => $role, 'name' => 'Campus Staff', 'email' => uniqid().'@campus.test', 'password' => 'Password1234']);
    }

    private function applied($student, $drive, string $stage = 'APPLIED'): Application
    {
        return Application::create(['drive_id' => $drive->id, 'student_id' => $student->id, 'stage' => $stage, 'applied_at' => now(), 'stage_updated_at' => now(), 'data_snapshot' => []]);
    }

    public function test_internship_with_shared_updates_is_kept_with_a_clear_message(): void
    {
        $student = $this->makeStudent('ST1');
        $intern = Experience::create(['type' => 'INTERNSHIP', 'student_id' => $student->id, 'organization' => 'Lab', 'role_title' => 'Intern', 'start_date' => today(), 'is_ongoing' => true, 'status' => 'SELF_DECLARED']);
        $this->actingAs($student->user)->post('/career/internships/'.$intern->id, ['progress' => 'Week 1'])->assertRedirect();
        $this->deleteJson('/student/x/experiences/'.$intern->id)->assertStatus(409)->assertSee('progress updates');

        // The page that holds the Edit and Delete buttons must open for a student with an entry.
        $this->get('/student/experience')->assertOk()->assertSee('/student/x/experiences/'.$intern->id);
        $this->assertNotNull($intern->fresh());
        DB::table('internship_updates')->delete();
        $this->deleteJson('/student/x/experiences/'.$intern->id)->assertSuccessful();
    }

    public function test_deleting_a_draft_returns_its_proposal_to_review(): void
    {
        $drive = $this->drive();
        $rec = $this->staff('recruiter');
        Recruiter::create(['user_id' => $rec->id, 'company_id' => $drive->company_id, 'is_active' => true, 'active_from' => today(), 'created_by' => $this->tpo->id]);
        $this->actingAs($rec)->post('/recruiter/proposals', ['title' => 'Analyst', 'description' => 'Reports', 'graduation_year' => 2029,
            'employment_type' => 'FULL_TIME', 'application_deadline' => now()->addDays(3)->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();
        $job = JobProposal::firstOrFail();
        $this->actingAs($this->tpo)->post('/tpo/proposals/'.$job->id, ['decision' => 'Approved'])->assertSessionHasNoErrors();
        $this->actingAs($this->tpo, 'sanctum')->deleteJson('/api/tpo/drives/'.$job->refresh()->drive_id)->assertSuccessful();
        $this->assertSame(['Pending', null], [$job->refresh()->status, $job->drive_id]);
    }

    public function test_round_results_stay_visible_and_read_only_after_the_decision(): void
    {
        $drive = $this->drive();
        $app = $this->applied($this->makeStudent('AD1'), $drive, 'HR');
        $this->actingAs($this->tpo)->post('/tpo/rounds/'.$drive->id, ['title' => 'Panel']);
        $round = DB::table('hiring_rounds')->value('id');
        $this->post("/tpo/results/$round/$app->id", ['score' => 91, 'verdict' => 'Pass', 'notes' => 'Strong answers'])->assertRedirect();
        foreach (['SELECTED', 'REJECTED'] as $stage) {
            $app->forceFill(['stage' => $stage])->save();
            $this->get('/tpo/hiring?drive='.$drive->id)->assertOk()->assertSee('Strong answers')->assertDontSee('Save evaluation');
        }
    }

    public function test_tpo_sees_suggestions_waiting_on_an_older_drive(): void
    {
        $old = $this->drive();
        $this->drive();
        $app = $this->applied($this->makeStudent('AD1'), $old);
        $app->forceFill(['recommended_by' => $this->tpo->id])->save();
        $this->actingAs($this->tpo)->get('/tpo/hiring')->assertOk()
            ->assertSee('Shortlist suggestions waiting')->assertSee('tpo/hiring?drive='.$old->id, false);
        $app->forceFill(['recommended_by' => null])->save();
        $this->get('/tpo/hiring')->assertDontSee('Shortlist suggestions waiting');
    }

    public function test_sessions_cannot_overlap_or_be_far_from_today(): void
    {
        $this->travelTo(Carbon::parse('2027-03-01 09:00', 'Asia/Kolkata'));
        $this->makeStudent('AA1');
        $trainer = $this->staff('trainer');
        $this->actingAs($this->tpo)->post('/training', ['title' => 'Lab', 'skill' => 'Aptitude', 'target' => 70, 'trainer_id' => $trainer->id,
            'graduation_year' => 2029, 'department_id' => $this->cse->id])->assertSessionHasNoErrors();
        $url = '/training/'.TrainingBatch::firstOrFail()->id.'/sessions';
        $add = fn (string $at, int $minutes = 60) => $this->post($url, ['title' => 'T', 'kind' => 'Workshop', 'venue' => 'Lab', 'starts_at' => $at, 'duration_minutes' => $minutes]);

        $add('2027-03-02T10:00', 90)->assertSessionHasNoErrors();
        $add('2027-03-02T10:05')->assertSessionHasErrors('starts_at');
        $add('2027-03-02T09:30')->assertSessionHasErrors('starts_at');
        $add('2027-03-02T11:29')->assertSessionHasErrors('starts_at');
        $add('2027-03-02T11:30')->assertSessionHasNoErrors();
        $add('2027-03-02T09:00')->assertSessionHasNoErrors();
        $add('2072-01-01T10:00')->assertSessionHasErrors('starts_at');
        $add('2020-01-01T10:00')->assertSessionHasErrors('starts_at');
        $this->assertSame(3, DB::table('training_sessions')->count());
    }
}
