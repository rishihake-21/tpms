<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Interview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesDriveFixtures;
use Tests\TestCase;

class StudentDashboardTest extends TestCase
{
    use CreatesDriveFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2027, 1, 7)->setTime(2, 0));
        $this->setUpDrives();
        config(['tpms.timezone' => 'Asia/Kolkata', 'tpms.result_grace_until' => null]);
    }

    public function test_dashboard_uses_the_signed_in_students_readiness_and_live_application_stages(): void
    {
        $student = $this->makeReady($this->makeStudent('UI101'));
        $drive = $this->drive(override: ['title' => 'Junior developer']);
        $this->drive(['min_cgpa' => 9], ['title' => 'High threshold']);
        $this->drive(override: ['title' => 'Expired role', 'application_deadline' => now()->subMinute()]);
        $this->drive(override: ['title' => 'Different batch', 'graduation_year' => 2028]);
        $this->actingAs($student->user)->get(route('student.dashboard'))
            ->assertOk()->assertSee('sanjivani-campus.jpg')->assertSee('sanjivani-university.png')
            ->assertSee('Junior developer')->assertSee(route('student.drives.apply', $drive))
            ->assertDontSee('High threshold')->assertDontSee('Expired role')->assertDontSee('Different batch')
            ->assertViewHas('counts', fn ($counts) => $counts['eligible'] === 1 && $counts['all'] === 3);

        $id = $this->postJson("/api/student/drives/{$drive->id}/apply", $this->consentPayload())->assertCreated()->json('data.id');
        Application::findOrFail($id)->update(['stage' => 'TECHNICAL']);
        $this->get(route('student.dashboard', ['tab' => 'shortlisted']))->assertOk()
            ->assertViewHas('counts', fn ($c) => $c['applied'] === 1 && $c['shortlisted'] === 1 && $c['eligible'] === 0)
            ->assertSee('#application-'.$id)->assertSee('Technical')->assertDontSee(route('student.drives.apply', $drive));

        $this->actingAs($this->makeStudent('UI102')->user)->get(route('student.dashboard'))
            ->assertOk()->assertSee('You cannot apply yet')->assertDontSee('#application-'.$id)
            ->assertViewHas('counts', fn ($c) => $c['applied'] === 0 && $c['shortlisted'] === 0 && $c['eligible'] === 0);
    }

    public function test_bookmarks_are_idempotent_private_and_never_grant_drive_access(): void
    {
        $owner = $this->makeStudent('UI201');
        $other = $this->makeStudent('UI202');
        $drive = $this->drive(override: ['title' => 'Bookmarked role']);
        $outside = $this->drive(branches: [$this->mechBranch]);
        $url = route('student.x.saved.store', $drive);
        $saved = route('student.dashboard', ['tab' => 'saved']);

        $this->post($url)->assertRedirect(route('login'));
        $this->actingAs($this->tpo)->post($url)->assertForbidden();
        $this->actingAs($owner->user)->post(route('student.x.saved.store', $outside))->assertNotFound();
        $this->post($url, ['student_id' => $other->id])->assertRedirect();
        $this->post($url)->assertRedirect();
        $this->assertDatabaseCount('saved_drives', 1);
        $this->assertDatabaseHas('saved_drives', ['student_id' => $owner->id, 'drive_id' => $drive->id]);
        $this->get($saved)->assertOk()->assertSee('Bookmarked role')->assertSee('Unsave')
            ->assertDontSee(route('student.drives.apply', $drive));
        $this->actingAs($other->user)->get($saved)->assertDontSee('Bookmarked role');
        $this->delete($url)->assertRedirect();
        $this->assertDatabaseCount('saved_drives', 1);

        $drive->departments()->sync([$this->mech->id]);
        $this->actingAs($owner->user)->get($saved)->assertDontSee('Bookmarked role');
        $this->get(route('student.drives.show', $drive))->assertNotFound();
        $this->delete($url)->assertRedirect();
        $this->assertDatabaseCount('saved_drives', 0);
    }

    public function test_search_package_filter_and_pagination_only_include_matching_drives(): void
    {
        $student = $this->makeReady($this->makeStudent());
        foreach (range(1, 6) as $i) {
            $this->drive(override: ['title' => 'Cloud role '.$i, 'location' => 'Pune', 'ctc_lpa' => 12]);
        }
        $this->drive(override: ['title' => 'Cloud apprentice', 'location' => 'Pune', 'ctc_lpa' => null]);
        $this->drive(override: ['title' => 'Cloud analyst', 'location' => 'Mumbai', 'ctc_lpa' => 15]);
        $this->drive(override: ['title' => 'Other job', 'location' => 'Pune', 'ctc_lpa' => 15]);
        $filters = ['q' => 'CLOUD', 'location' => 'Pune', 'minimum' => 12];
        $this->actingAs($student->user)->get(route('student.dashboard', $filters))
            ->assertOk()->assertSee('Cloud role 1')->assertDontSee('Cloud role 6')
            ->assertDontSee('Cloud apprentice')->assertDontSee('Cloud analyst')->assertDontSee('Other job')
            ->assertSee('Page 1 of 2');
        $this->get(route('student.dashboard', $filters + ['page' => 2]))
            ->assertOk()->assertDontSee('Cloud role 1')->assertSee('Cloud role 6');
        $this->get(route('student.dashboard', ['day' => 'invalid', 'q' => ['invalid']]))->assertOk();
    }

    public function test_calendar_groups_interviews_by_campus_date_and_preserves_multiple_slots(): void
    {
        $student = $this->makeStudent();
        $application = Application::create([
            'student_id' => $student->id, 'drive_id' => $this->drive()->id, 'stage' => 'SHORTLISTED',
            'applied_at' => now(), 'stage_updated_at' => now(), 'data_snapshot' => [],
        ]);
        foreach (['Room A', 'Room B'] as $i => $venue) {
            $start = now('UTC')->setTime(19 + $i, 0);
            Interview::create([
                'student_id' => $student->id, 'application_id' => $application->id, 'round' => 'TECHNICAL',
                'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes(30), 'venue' => $venue,
                'created_by' => $this->tpo->id,
            ]);
        }
        $this->actingAs($student->user)->get(route('student.dashboard'))->assertOk()
            ->assertViewHas('interviewCount', 2)->assertSee('12:30 AM')->assertSee('Room A')->assertSee('Room B');
        $this->get(route('student.dashboard', ['day' => '2027-01-07']))->assertOk()
            ->assertDontSee('Room A')->assertDontSee('Room B')->assertSee('Next interview');
    }
}
