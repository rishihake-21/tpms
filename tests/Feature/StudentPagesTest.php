<?php

namespace Tests\Feature;

use App\Enums\AdmissionType;
use App\Enums\DriveStatus;
use App\Enums\Role;
use App\Models\Company;
use App\Models\PlacementDrive;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\Support\CreatesTpmsFixtures;
use Tests\TestCase;

/**
 * The Blade portal on top of the student module. Needs PostgreSQL like StudentModuleTest.
 * It checks the wiring: who may see the pages, that every page renders, and that the write routes
 * under /student/x/* behave like the API (same validation, same 423 for a locked profile).
 */
class StudentPagesTest extends TestCase
{
    use CreatesTpmsFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTpms();
    }

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get('/student/dashboard')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('Sign in');
    }

    public function test_a_student_can_sign_in_and_sees_the_dashboard(): void
    {
        $student = $this->makeStudent('S100');

        $this->post('/login', ['email' => $student->user->email, 'password' => 'Password123'])
            ->assertRedirect(route('student.dashboard'));

        $this->get(route('student.dashboard'))
            ->assertOk()
            ->assertSee('Welcome, Student')
            ->assertSee('Application readiness')
            ->assertSee('You cannot apply yet');
    }

    public function test_a_wrong_password_is_refused_with_one_message(): void
    {
        $student = $this->makeStudent('S101');

        $this->from('/login')->post('/login', ['email' => $student->user->email, 'password' => 'nope'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_staff_cannot_use_the_student_portal(): void
    {
        $coordinator = $this->makeCoordinator();

        $this->from('/login')->post('/login', ['email' => $coordinator->email, 'password' => 'Password123'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($coordinator)->get(route('student.dashboard'))->assertForbidden();
    }

    public function test_every_page_renders_for_a_regular_and_a_lateral_student(): void
    {
        foreach ([AdmissionType::REGULAR, AdmissionType::LATERAL] as $i => $type) {
            $student = $this->makeStudent('P' . $i, $type, 5);
            $this->actingAs($student->user);

            foreach (['dashboard', 'profile', 'academic', 'experience', 'documents', 'notifications'] as $page) {
                $this->get(route("student.$page"))->assertOk();
            }
            $this->get(route('student.documents', ['history' => 1]))->assertOk();
            $this->get(route('student.notifications', ['unread' => 1]))->assertOk();
        }
    }

    public function test_the_academic_page_lists_the_required_records_for_the_admission_type(): void
    {
        $lateral = $this->makeStudent('L200', AdmissionType::LATERAL, 5);

        $this->actingAs($lateral->user)->get(route('student.academic'))
            ->assertOk()
            ->assertSee('Diploma')
            ->assertSee('Semester 3')
            ->assertSee('Semester 4')
            ->assertDontSee('Semester 1');
    }

    public function test_profile_and_record_writes_work_through_the_session_routes(): void
    {
        $student = $this->makeStudent('S300', AdmissionType::REGULAR, 3);
        $this->actingAs($student->user);

        $this->patchJson(route('student.x.profile.update'), ['current_city' => 'Pune'])->assertOk();
        $this->assertDatabaseHas('students', ['id' => $student->id, 'current_city' => 'Pune']);

        $this->patchJson(route('student.x.profile.update'), ['phone' => '12345'])->assertStatus(422);

        $id = $this->postJson(route('student.x.academic.store'), [
            'level' => 'TENTH', 'percentage' => 88.4, 'document' => $this->pdf(),
        ])->assertCreated()->json('data.id');

        $this->postJson(route('student.x.academic.submit', $id))->assertOk()->assertJsonPath('data.status', 'PENDING');

        $this->get(route('student.academic'))->assertOk()->assertSee('In review');
    }

    public function test_a_locked_profile_shows_the_banner_and_refuses_writes(): void
    {
        $student = $this->makeStudent('S400');
        $student->forceFill(['profile_locked_at' => now()])->save();
        $this->actingAs($student->user);

        $this->get(route('student.profile'))->assertOk()->assertSee('Your profile is locked');
        $this->patchJson(route('student.x.profile.update'), ['current_city' => 'Nashik'])->assertStatus(423);
    }

    public function test_downloads_are_only_for_the_owner(): void
    {
        $owner = $this->makeStudent('S500');
        $other = $this->makeStudent('S501');

        $this->actingAs($owner->user)->postJson(route('student.x.documents.store'), [
            'document_type' => 'RESUME', 'document' => $this->pdf('resume.pdf'),
        ])->assertCreated();
        $uuid = $owner->documents()->firstOrFail()->uuid;

        $this->actingAs($owner->user)->get(route('student.documents.download', $uuid))->assertOk();
        $this->actingAs($other->user)->get(route('student.documents.download', $uuid))->assertForbidden();
    }

    public function test_forgot_password_page_renders_for_guests_and_resets_active_accounts(): void
    {
        Notification::fake();

        $this->get(route('password.request'))->assertOk()->assertSee('Forgot password');

        $student = $this->makeStudent('S599');
        $student->user->createToken('tpms', ['*'], now()->addDays(7));
        DB::table('sessions')->insert([
            'id' => 'before-password-reset', 'user_id' => $student->user_id,
            'payload' => '', 'last_activity' => now()->timestamp,
        ]);
        $inactive = $this->makeStudent('S598');
        $inactive->user->forceFill(['is_active' => false])->save();

        // Unknown and inactive emails return the same generic status without sending a reset email.
        $this->post(route('password.email'), ['email' => 'nobody@college.test'])
            ->assertRedirect()
            ->assertSessionHas('status');
        $this->post(route('password.email'), ['email' => $inactive->user->email])
            ->assertRedirect()
            ->assertSessionHas('status');
        Notification::assertNothingSent();

        // Active user receives a reset token, can load the form, reset password, and old tokens are revoked.
        $this->post(route('password.email'), ['email' => strtoupper($student->user->email)])
            ->assertRedirect()
            ->assertSessionHas('status');

        Notification::assertSentTo($student->user, ResetPasswordNotification::class);
        $notification = Notification::sent($student->user, ResetPasswordNotification::class)->sole();
        $this->get($notification->toMail($student->user)->actionUrl)
            ->assertOk()
            ->assertSee('Reset password')
            ->assertSee($student->user->email)
            ->assertSee($notification->token);

        $reset = [
            'token' => $notification->token,
            'email' => $student->user->email,
            'password' => 'NewStrongPass99',
            'password_confirmation' => 'NewStrongPass99',
        ];
        $this->post(route('password.update'), $reset)->assertRedirect(route('login'))
            ->assertSessionHas('status', 'Password changed.');

        $this->assertTrue(Hash::check('NewStrongPass99', $student->user->fresh()->password));
        $this->assertSame(0, $student->user->tokens()->count());
        $this->assertDatabaseMissing('sessions', ['id' => 'before-password-reset']);
        $this->post(route('password.update'), $reset)->assertSessionHasErrors('email');
    }

    public function test_an_expired_password_reset_link_leaves_the_password_and_api_token_unchanged(): void
    {
        Notification::fake();
        $user = $this->makeStudent('S597')->user;
        $user->createToken('tpms', ['*'], now()->addDays(7));
        $this->post(route('password.email'), ['email' => $user->email])->assertRedirect();
        $notification = Notification::sent($user, ResetPasswordNotification::class)->sole();

        $this->travel(config('auth.passwords.users.expire') + 1)->minutes();
        $this->post(route('password.update'), [
            'token' => $notification->token, 'email' => $user->email,
            'password' => 'NewStrongPass99', 'password_confirmation' => 'NewStrongPass99',
        ])->assertSessionHasErrors('email');
        $this->assertSame($user->password, $user->fresh()->password);
        $this->assertSame(1, $user->tokens()->count());
    }

    public function test_drive_apply_page_renders_resume_status_and_scopes_visibility(): void
    {
        $student = $this->makeStudent('S600');
        $tpo = User::create([
            'name' => 'TPO',
            'email' => 'tpo-apply-test@college.test',
            'password' => 'Password123',
            'role' => Role::TPO,
            'is_active' => true,
        ]);
        $company = Company::create([
            'name' => 'Acme Hiring',
            'is_active' => true,
            'created_by' => $tpo->id,
        ]);

        $published = PlacementDrive::create([
            'company_id' => $company->id,
            'title' => 'Graduate Engineer',
            'employment_type' => 'FULL_TIME',
            'graduation_year' => $student->graduation_year,
            'application_deadline' => now()->addDays(5),
            'status' => DriveStatus::PUBLISHED,
            'published_at' => now(),
            'created_by' => $tpo->id,
        ]);
        $published->departments()->sync([$student->department_id]);

        $draft = PlacementDrive::create([
            'company_id' => $company->id,
            'title' => 'Internal Draft Role',
            'employment_type' => 'FULL_TIME',
            'graduation_year' => $student->graduation_year,
            'application_deadline' => now()->addDays(5),
            'status' => DriveStatus::DRAFT,
            'created_by' => $tpo->id,
        ]);
        $draft->departments()->sync([$student->department_id]);

        $otherDept = PlacementDrive::create([
            'company_id' => $company->id,
            'title' => 'Mechanical Engineer',
            'employment_type' => 'FULL_TIME',
            'graduation_year' => $student->graduation_year,
            'application_deadline' => now()->addDays(5),
            'status' => DriveStatus::PUBLISHED,
            'published_at' => now(),
            'created_by' => $tpo->id,
        ]);
        $otherDept->departments()->sync([$this->mech->id]);

        $this->actingAs($student->user)->postJson(route('student.x.documents.store'), [
            'document_type' => 'RESUME', 'document' => $this->pdf('cv.pdf'),
        ])->assertCreated();

        $this->actingAs($student->user)
            ->get(route('student.drives.apply', $published))
            ->assertOk()
            ->assertSee('cv.pdf')
            ->assertSee('Pending')
            ->assertDontSee('UI-only change');

        $this->actingAs($student->user)
            ->get(route('student.drives.apply', $draft))
            ->assertNotFound();

        $this->actingAs($student->user)
            ->get(route('student.drives.apply', $otherDept))
            ->assertNotFound();
    }

    public function test_opting_out_with_truthy_integer_requires_opt_out_reason(): void
    {
        $student = $this->makeStudent('S601');

        $this->actingAs($student->user)
            ->patchJson(route('student.x.profile.update'), ['opted_out_of_placement' => 1])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['opt_out_reason']);
    }
}
