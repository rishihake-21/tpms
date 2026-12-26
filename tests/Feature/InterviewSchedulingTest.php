<?php

namespace Tests\Feature;

use App\Mail\StudentUpdate;
use App\Models\Application;
use Illuminate\Support\Facades\Mail;
use App\Models\Interview;
use App\Models\PlacementDrive;
use App\Models\Student;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use RuntimeException;
use Tests\Support\CreatesDriveFixtures;
use Tests\TestCase;

class InterviewSchedulingTest extends TestCase
{
    use CreatesDriveFixtures, RefreshDatabase;

    private PlacementDrive $drive;

    private Student $first;

    private Student $second;

    private Application $one;

    private Application $two;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2027, 1, 7)->setTime(2, 0));
        config(['tpms.timezone' => 'Asia/Kolkata']);
        $this->setUpDrives();
        $this->drive = $this->drive();
        $this->first = $this->makeStudent('CSE101');
        $this->second = $this->makeStudent('CSE102');
        $this->one = $this->candidate($this->drive, $this->first);
        $this->two = $this->candidate($this->drive, $this->second);
        $this->actingAs($this->tpo);
    }

    private function candidate(PlacementDrive $drive, Student $student, string $stage = 'SHORTLISTED'): Application
    {
        return Application::create([
            'drive_id' => $drive->id, 'student_id' => $student->id, 'stage' => $stage,
            'applied_at' => now(), 'stage_updated_at' => now(), 'data_snapshot' => [],
        ]);
    }

    private function endpoint(?PlacementDrive $drive = null): string
    {
        return '/api/tpo/drives/'.($drive ?? $this->drive)->id.'/interviews';
    }

    private function timing(string $hour = '10:00', string $venue = 'Hall A'): array
    {
        return ['starts_at' => '2027-01-08T'.$hour, 'duration_minutes' => 30, 'venue' => $venue];
    }

    private function batch(array $ids, string $hour = '10:00', string $venue = 'Hall A', string $round = 'TECHNICAL'): array
    {
        return ['application_ids' => $ids, 'round' => $round] + $this->timing($hour, $venue);
    }

    public function test_interview_reminder_only_runs_once_before_an_active_slot(): void
    {
        Mail::fake();
        $this->postJson($this->endpoint(), $this->batch([$this->one->id, $this->two->id]))->assertCreated();
        $this->artisan('tpms:reminders')->assertSuccessful();
        Mail::assertSent(StudentUpdate::class, 2);
        $slot = Interview::orderBy('starts_at')->first();
        $this->travelTo($slot->starts_at->subMinutes(50));
        $this->artisan('tpms:reminders')->assertSuccessful();
        $this->artisan('tpms:reminders')->assertSuccessful();
        Mail::assertSent(StudentUpdate::class, 3);
        Mail::assertSent(StudentUpdate::class, fn ($m) => $m->hasTo($this->first->user->email)
            && $m->notice['kind'] === 'interview_reminder' && str_contains($m->render(), 'Hall A'));
    }

    public function test_preview_is_read_only_and_consecutive_slots_follow_selection_order_in_campus_time(): void
    {
        $batch = $this->batch([$this->two->id, $this->one->id]);
        $this->postJson($this->endpoint().'/preview', $batch)->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.student.university_id', 'CSE102')
            ->assertJsonPath('data.1.local_start', '2027-01-08T10:30');
        $this->assertDatabaseCount('interviews', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'interview.scheduled']);

        $this->postJson($this->endpoint(), $batch)->assertCreated()
            ->assertJsonPath('data.0.starts_at', '2027-01-08T04:30:00.000000Z')
            ->assertJsonPath('data.1.starts_at', '2027-01-08T05:00:00.000000Z')
            ->assertJsonPath('data.1.version', 1);
        $this->assertDatabaseCount('interviews', 2);
        $this->assertDatabaseCount('notifications', 2);
        $this->assertSame(2, DB::table('audit_logs')->where('action', 'interview.scheduled')->count());
        $this->assertSame('SHORTLISTED', $this->one->fresh()->stage->value);
        $this->getJson($this->endpoint())->assertOk()->assertJsonCount(2, 'data');

        $this->actingAs($this->first->user);
        $this->getJson('/api/student/interviews?student_id='.$this->second->id)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.application_id', $this->one->id)
            ->assertJsonPath('data.0.timezone', 'Asia/Kolkata')
            ->assertJsonMissingPath('data.0.student')->assertJsonMissingPath('data.0.created_by');
        $this->getJson('/api/student/notifications')->assertOk()->assertSee('interview_scheduled');
    }

    public function test_student_pages_show_only_personal_bookings_and_keep_a_destination_after_cancellation(): void
    {
        $this->get(route('tpo.drives.interviews', $this->drive))->assertOk()->assertSee('CSE101')->assertSee('CSE102');
        $meeting = 'https://meet.example.test/cse101';
        $id = $this->postJson($this->endpoint(), $this->batch([$this->one->id], '10:00', $meeting))
            ->assertCreated()->json('data.0.id');
        $this->postJson($this->endpoint(), $this->batch([$this->two->id], '10:00', 'Hall <B>'))->assertCreated();

        $this->actingAs($this->first->user);
        foreach (['/student/dashboard', '/student/applications'] as $url) {
            $this->get($url)->assertOk()->assertSee('href="'.$meeting.'"', false)
                ->assertSee('Join online meeting')->assertSee('10:00 AM')->assertDontSee('Hall <B>');
        }
        $this->actingAs($this->second->user)->get('/student/applications')->assertOk()
            ->assertDontSee($meeting)->assertDontSee('Join online meeting')
            ->assertSee('Hall <B>')->assertDontSee('Hall <B>', false);

        $this->actingAs($this->tpo)->postJson("/api/tpo/interviews/$id/cancel", [
            'version' => 1, 'reason' => 'Panel unavailable',
        ])->assertOk();
        $this->actingAs($this->first->user)->get('/student/notifications')->assertOk()
            ->assertSee('Panel unavailable')->assertSee(route('student.applications').'#interviews');
        $this->get('/student/applications')->assertOk()->assertSee('id="interviews"', false)
            ->assertSee('You have no upcoming interviews.')->assertDontSee($meeting);
    }

    public function test_an_interrupted_batch_rolls_back_bookings_audit_records_and_notices_together(): void
    {
        Mail::fake();
        Event::listen('eloquent.creating: '.Interview::class, function (Interview $slot) {
            if ($slot->application_id === $this->two->id) {
                throw new RuntimeException('Second booking interrupted');
            }
        });
        $this->withoutExceptionHandling();
        try {
            $this->postJson($this->endpoint(), $this->batch([$this->one->id, $this->two->id]));
            $this->fail('The batch should have been interrupted.');
        } catch (RuntimeException $e) {
            $this->assertSame('Second booking interrupted', $e->getMessage());
        }
        $this->assertDatabaseCount('interviews', 0);
        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'interview.scheduled']);
        Mail::assertNothingSent();
    }

    public function test_partial_overlap_for_one_student_rejects_the_whole_batch_across_companies(): void
    {
        $other = $this->drive();
        $app = $this->candidate($other, $this->second);
        $this->postJson($this->endpoint($other), $this->batch([$app->id], '10:45', 'Lab B'))->assertCreated();
        $batch = $this->batch([$this->one->id, $this->two->id]);
        $this->postJson($this->endpoint().'/preview', $batch)->assertUnprocessable()->assertSee('CSE102');
        $this->postJson($this->endpoint(), $batch)->assertUnprocessable()->assertSee('already has an interview');
        $this->assertDatabaseCount('interviews', 1);
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseMissing('audit_logs', ['student_id' => $this->first->id, 'action' => 'interview.scheduled']);
    }

    public function test_venue_conflicts_ignore_case_and_spaces_and_back_to_back_slots_are_valid(): void
    {
        $this->postJson($this->endpoint(), $this->batch([$this->one->id]))->assertCreated();
        $this->postJson($this->endpoint(), $this->batch([$this->two->id], '10:15', '  haLL    A  '))
            ->assertUnprocessable()->assertSee('already reserved');
        $this->postJson($this->endpoint(), $this->batch([$this->two->id], '10:30'))->assertCreated();
        $this->postJson($this->endpoint(), $this->batch([$this->one->id], '15:00'))->assertUnprocessable()->assertSee('already scheduled');
        $this->postJson($this->endpoint(), $this->batch([$this->one->id], '10:30', 'Hall B', 'HR'))->assertCreated();
    }

    public function test_a_conflict_after_preview_is_rechecked_and_a_failed_reschedule_preserves_the_original(): void
    {
        $batch = $this->batch([$this->two->id]);
        $this->postJson($this->endpoint().'/preview', $batch)->assertOk();
        $this->postJson($this->endpoint(), $this->batch([$this->one->id]))->assertCreated();
        $this->postJson($this->endpoint(), $batch)->assertUnprocessable();
        $id = $this->postJson($this->endpoint(), $this->batch([$this->two->id], '12:00'))->assertCreated()->json('data.0.id');
        $this->patchJson("/api/tpo/interviews/$id", ['version' => 1] + $this->timing())->assertUnprocessable();
        $this->assertSame('12:00', Interview::findOrFail($id)->starts_at->setTimezone('Asia/Kolkata')->format('H:i'));
        $this->assertDatabaseCount('notifications', 2);
    }

    public function test_changes_are_versioned_audited_and_notified_and_cancelled_slots_can_be_reused(): void
    {
        Mail::fake();
        $id = $this->postJson($this->endpoint(), $this->batch([$this->one->id]))->assertCreated()->json('data.0.id');
        $url = "/api/tpo/interviews/$id";
        $this->patchJson($url, ['version' => 1] + $this->timing('12:00', 'Room 9'))->assertOk()
            ->assertJsonPath('data.version', 2)->assertJsonPath('data.venue', 'Room 9');
        $this->patchJson($url, ['version' => 1] + $this->timing('14:00'))->assertConflict();
        $this->postJson($url.'/cancel', ['version' => 1, 'reason' => 'Stale request'])->assertConflict();
        $this->postJson($url.'/cancel', ['version' => 2])->assertUnprocessable();
        $this->postJson($url.'/cancel', ['version' => 2, 'reason' => 'Panel unavailable'])->assertOk();
        Mail::assertSent(StudentUpdate::class, 3);
        Mail::assertSent(StudentUpdate::class, fn ($m) => $m->notice['kind'] === 'interview_rescheduled');
        Mail::assertSent(StudentUpdate::class, fn ($m) => $m->notice['kind'] === 'interview_cancelled');
        $this->patchJson($url, ['version' => 3] + $this->timing())->assertConflict();
        $this->getJson($this->endpoint())->assertJsonCount(0, 'data');
        $this->assertDatabaseHas('audit_logs', ['action' => 'interview.rescheduled', 'subject_id' => $id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'interview.cancelled', 'subject_id' => $id]);
        $this->postJson($this->endpoint(), $this->batch([$this->two->id], '12:00', 'Room 9'))->assertCreated();
        $this->actingAs($this->first->user);
        $this->getJson('/api/student/interviews')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/student/notifications')->assertOk()->assertSee('interview_rescheduled')
            ->assertSee('interview_cancelled')->assertSee('Panel unavailable');
    }

    public function test_scheduling_rejects_invalid_times_stages_and_cross_drive_ids_and_allows_closed_applications(): void
    {
        $other = $this->candidate($this->drive(), $this->first);
        $this->two->update(['stage' => 'APPLIED']);
        $batch = $this->batch([$this->one->id]);
        foreach ([
            ['application_ids' => [$other->id]], ['application_ids' => [$this->two->id]],
            ['application_ids' => [$this->one->id, $this->one->id]], ['round' => 'PLACED'],
            ['starts_at' => '2027-01-07T07:30'], ['starts_at' => '2027-02-31T10:00'],
            ['duration_minutes' => 0], ['venue' => '   '],
        ] as $bad) {
            $this->postJson($this->endpoint(), $bad + $batch)->assertUnprocessable();
        }
        $this->one->update(['stage' => 'HR']);
        $this->postJson($this->endpoint(), $batch)->assertUnprocessable();
        $batch['round'] = 'HR';
        $this->drive->update(['status' => 'DRAFT']);
        $this->postJson($this->endpoint(), $batch)->assertConflict();
        $this->drive->update(['status' => 'CLOSED']);
        $this->postJson($this->endpoint(), $batch)->assertCreated();
        $this->assertDatabaseCount('interviews', 1);
    }

    public function test_withdrawal_and_bulk_stage_updates_release_obsolete_slots_only(): void
    {
        $this->postJson($this->endpoint(), $this->batch([$this->one->id, $this->two->id]))->assertCreated();
        $this->postJson($this->endpoint(), $this->batch([$this->two->id], '13:00', 'Hall B', 'HR'))->assertCreated();
        $this->actingAs($this->first->user)->postJson("/api/student/applications/{$this->one->id}/withdraw")->assertOk();
        $this->assertSame(2, Interview::query()->upcoming()->count());
        $this->actingAs($this->tpo)->postJson("/api/tpo/drives/{$this->drive->id}/applications/bulk-stage", [
            'stage' => 'HR', 'application_ids' => [$this->two->id],
        ])->assertOk();
        $this->assertSame('HR', Interview::query()->upcoming()->sole()->round);
        $this->postJson("/api/tpo/applications/{$this->two->id}/stage", ['stage' => 'REJECTED'])->assertOk();
        $this->assertSame(0, Interview::query()->upcoming()->count());
    }

    public function test_drive_cancellation_and_expiration_do_not_delete_history(): void
    {
        $this->postJson($this->endpoint(), $this->batch([$this->one->id, $this->two->id]))->assertCreated();
        $this->travelTo(now()->setDate(2027, 1, 8)->setTime(5, 0));
        $this->getJson($this->endpoint())->assertJsonCount(1, 'data')->assertJsonPath('data.0.can_change', false);
        $this->postJson("/api/tpo/drives/{$this->drive->id}/cancel", ['reason' => 'The company cancelled recruitment'])->assertOk();
        $this->assertDatabaseCount('interviews', 2);
        $this->assertSame(1, Interview::query()->whereNotNull('cancelled_at')->count());
        $this->assertSame(0, Interview::query()->upcoming()->count());
    }

    public function test_only_tpo_can_manage_bookings_and_only_students_can_open_their_personal_schedule(): void
    {
        $this->getJson('/api/student/interviews')->assertForbidden();
        foreach ([$this->first->user, $this->makeCoordinator()] as $user) {
            $this->actingAs($user);
            $this->get(route('tpo.drives.interviews', $this->drive))->assertForbidden();
            $this->getJson($this->endpoint())->assertForbidden();
            $this->postJson($this->endpoint(), $this->batch([$this->one->id]))->assertForbidden();
            $this->patchJson('/api/tpo/interviews/1', [])->assertForbidden();
            $this->postJson('/api/tpo/interviews/1/cancel')->assertForbidden();
        }
        $this->assertDatabaseCount('interviews', 0);
    }

    public function test_database_exclusions_protect_both_resources_even_when_bypassing_the_preview(): void
    {
        $this->postJson($this->endpoint(), $this->batch([$this->one->id]))->assertCreated();
        $original = Interview::query()->sole();
        foreach ([[$this->two, 'HALL   a', 'venue'], [$this->one, 'Room B', 'student']] as [$app, $venue, $resource]) {
            try {
                DB::transaction(fn () => $original->replicate(['venue_key'])->fill([
                    'application_id' => $app->id, 'student_id' => $app->student_id, 'venue' => $venue,
                ])->save());
                $this->fail("Expected $resource exclusion.");
            } catch (QueryException $e) {
                $this->assertSame('23P01', $e->getCode());
                $this->assertStringContainsString("interview_{$resource}_overlap", $e->getMessage());
            }
        }
    }
}
