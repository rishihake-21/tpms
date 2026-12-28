<?php

namespace Tests\Feature;

use App\Mail\DriveAccess;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\DriveShare;
use App\Models\PlacementDrive;
use App\Services\ApplicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CreatesDriveFixtures;
use Tests\TestCase;

class DriveShareTest extends TestCase
{
    use CreatesDriveFixtures, RefreshDatabase;

    private PlacementDrive $job;
    private Application $applicant;
    private string $manage;
    private string $link;
    private string $gate;
    private DriveShare $share;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpDrives();
        Mail::fake();
        $this->job = $this->drive();
        $student = $this->makeReady($this->makeStudent('AP101'));
        $student->forceFill(['personal_email'=>'private@home.test','phone'=>'9876543210'])->save();
        $this->applicant = app(ApplicationService::class)->apply($student, $this->job, $student->user, $this->consentPayload()['declarations']);
        $this->manage = route('tpo.shares.index', $this->job);
    }

    private function invite(bool $files = false): void
    {
        $this->actingAs($this->tpo)->get($this->manage)->assertOk()->assertSee('1 eligible applicant');
        $this->post($this->manage, ['recipient'=>'hiring@company.test','include_resumes'=>$files])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->share = DriveShare::latest('id')->firstOrFail();
        $mail = Mail::sent(DriveAccess::class)->last();
        $this->assertTrue($mail->hasTo('hiring@company.test'));
        $this->link = $mail->link;
        $this->assertStringContainsString($this->link, $mail->render());
        $this->gate = route('share.gate', $this->share->reference);
        Auth::logout();
        $this->flushSession();
        $this->get($this->link)->assertRedirect($this->gate);
        $this->get($this->gate)->assertOk()->assertDontSee('AP101')->assertDontSee('hiring@company.test');
    }

    private function code(): string
    {
        $this->post($this->gate.'/code', ['email'=>'someone@else.test'])->assertRedirect($this->gate)->assertSessionHasNoErrors();
        $mail = Mail::sent(DriveAccess::class)->last();
        $this->assertTrue($mail->hasTo('hiring@company.test'));
        $this->assertStringContainsString($mail->code, $mail->render());

        return $mail->code;
    }

    private function unlock(): void
    {
        $this->post($this->gate.'/verify', ['code'=>$this->code()])->assertRedirect($this->gate.'/applicants');
    }

    public function test_csv_and_list_require_verification_and_exclude_unconsented_and_unrelated_applications(): void
    {
        foreach (['other','withdrawn','legacy','wrongcompany'] as $case) {
            $snapshot = $this->applicant->data_snapshot;
            if ($case === 'legacy') {
                unset($snapshot['consent']);
            }
            if ($case === 'wrongcompany') {
                $snapshot['consent']['company_id'] = $this->job->company_id+1;
            }
            Application::create(['student_id'=>$this->makeStudent('EXCLUDED'.$case)->id,
                'drive_id'=>$case === 'other' ? $this->drive()->id : $this->job->id,
                'stage'=>$case === 'withdrawn' ? 'WITHDRAWN' : 'APPLIED',
                'stage_updated_at'=>now(),'applied_at'=>now(),'data_snapshot'=>$snapshot]);
        }
        $this->invite();
        $this->get($this->gate.'/applicants.csv')->assertForbidden();
        $this->get($this->gate.'/applicants')->assertForbidden();
        $this->unlock();
        $this->get($this->gate.'/applicants')->assertOk()->assertSee('AP101')->assertDontSee('EXCLUDED')
            ->assertDontSee('9876543210')->assertDontSee('private@home.test')->assertDontSee('Download résumé');
        $response = $this->get($this->gate.'/applicants.csv')->assertOk();
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $csv = $response->streamedContent();
        $this->assertStringContainsString('AP101', $csv);
        foreach (['EXCLUDED','9876543210','private@home.test','resume_uuid'] as $secret) {
            $this->assertStringNotContainsString($secret, $csv);
        }
        $this->applicant->update(['stage'=>'SHORTLISTED']);
        $this->get($this->gate.'/applicants')->assertSee('private@home.test')->assertSee('9876543210');
        $this->get($this->gate.'/resume/'.$this->applicant->id)->assertNotFound();
        $event = AuditLog::where('action','share.csv_download')->firstOrFail();
        $this->assertSame('hiring@company.test',$event->meta['recipient']);
        $this->assertNull($event->actor_id);
        $this->assertDatabaseHas('audit_logs',['action'=>'share.opened','subject_id'=>$this->share->id]);
        $this->actingAs($this->tpo)->get($this->manage)->assertOk()->assertSee('Csv download');
    }

    private function olderConsent(): void
    {
        $snapshot = $this->applicant->data_snapshot;
        $snapshot['consent']['version'] = 2;
        $this->applicant->update(['data_snapshot'=>$snapshot]);
    }

    public function test_current_consent_shares_resume_before_shortlisting_but_not_contact_fields(): void
    {
        $this->invite(true);
        $this->unlock();
        $file = $this->applicant->student->documents()->where('is_primary',true)->firstOrFail();
        Storage::disk($file->disk)->put($file->path,'full resume');
        $this->get($this->gate.'/applicants')->assertOk()->assertSee('Download résumé')
            ->assertDontSee('9876543210')->assertDontSee('private@home.test');
        $this->assertSame('full resume',$this->get($this->gate.'/resume/'.$this->applicant->id)->assertOk()->streamedContent());
    }

    public function test_wrong_codes_disable_the_link_even_across_new_codes(): void
    {
        $this->invite();
        for ($round=0; $round<4; $round++) {
            $this->assertNull($this->share->refresh()->revoked_at);
            $code = $this->code();
            $wrong = $code === '000000' ? '111111' : '000000';
            for ($attempt=0; $attempt<5; $attempt++) {
                $this->post($this->gate.'/verify',['code'=>$wrong])->assertSessionHasErrors('code');
            }
            $this->travel(11)->minutes();
        }
        $this->assertNotNull($this->share->refresh()->revoked_at);
        $this->assertDatabaseHas('audit_logs',['action'=>'share.locked','subject_id'=>$this->share->id]);
        $this->get($this->link)->assertNotFound();
    }

    public function test_tpo_sees_link_times_in_campus_time(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2027-03-01 13:18', 'Asia/Kolkata'));
        $this->invite();
        $this->actingAs($this->tpo)->get($this->manage)->assertOk()->assertSee('Expires 15 Mar 2027, 13:18 IST');
    }

    public function test_early_resume_needs_exact_file_clearance_and_is_removed_on_withdrawal(): void
    {
        $this->olderConsent();
        $this->invite(true);
        $this->unlock();
        $file = $this->applicant->student->documents()->where('is_primary',true)->firstOrFail();
        Storage::disk($file->disk)->put($file->path,'approved resume');
        $url = $this->gate.'/resume/'.$this->applicant->id;
        $this->get($url)->assertNotFound();
        $review = $this->manage.'/review/'.$this->applicant->id.'/'.$file->uuid;
        $this->actingAs($this->tpo)->post($review,['action'=>'clear'])->assertSessionHasErrors('checked');
        $this->post($review,['action'=>'clear','checked'=>1])->assertRedirect()->assertSessionHasNoErrors();
        Auth::logout();
        $this->get($this->gate.'/applicants')->assertSee('Download résumé')->assertDontSee('private@home.test');
        $this->assertSame('approved resume',$this->get($url)->assertOk()->streamedContent());
        $this->assertDatabaseHas('audit_logs',['action'=>'share.resume_download','subject_id'=>$this->share->id]);
        $this->actingAs($this->tpo)->post($review,['action'=>'remove'])->assertRedirect()->assertSessionHasNoErrors();
        Auth::logout();
        $this->get($url)->assertNotFound();
        $this->applicant->update(['stage'=>'SHORTLISTED']);
        $this->get($url)->assertOk();
        $this->applicant->update(['stage'=>'WITHDRAWN']);
        $this->get($url)->assertNotFound();
        $this->get($this->gate.'/applicants')->assertDontSee('AP101');
    }

    public function test_code_is_single_use_bound_to_requesting_browser_and_expires(): void
    {
        $this->invite();
        $code = $this->code();
        $this->flushSession();
        $this->get($this->link);
        $this->post($this->gate.'/verify',compact('code'))->assertSessionHasErrors('code');
        $this->travel(2)->minutes();
        $code = $this->code();
        $this->travel(11)->minutes();
        $this->post($this->gate.'/verify',compact('code'))->assertSessionHasErrors('code');
        $this->unlock();
        $this->assertNull($this->share->refresh()->code_hash);
        $this->travel(31)->minutes();
        $this->get($this->gate.'/applicants')->assertForbidden();
        $this->post($this->gate.'/verify',['code'=>Mail::sent(DriveAccess::class)->last()->code])->assertSessionHasErrors('code');
    }

    public function test_attempt_limit_and_resend_cooldown(): void
    {
        $this->invite();
        $code = $this->code();
        $this->post($this->gate.'/code')->assertSessionHasErrors('code');
        Mail::assertSent(DriveAccess::class,2);
        for ($attempt=0; $attempt<5; $attempt++) {
            $this->post($this->gate.'/verify',['code'=>'000000'])->assertSessionHasErrors('code');
        }
        $this->post($this->gate.'/verify',compact('code'))->assertSessionHasErrors('code');
        $this->get($this->gate.'/applicants.csv')->assertForbidden();
    }

    public function test_revocation_blocks_verified_browsers_and_is_tpo_and_drive_scoped(): void
    {
        $this->actingAs($this->applicant->student->user)->post($this->manage,['recipient'=>'hr@company.test'])->assertForbidden();
        $this->invite();
        $this->unlock();
        $this->actingAs($this->tpo)->post(route('tpo.shares.revoke',[$this->drive(),$this->share]))->assertNotFound();
        $this->post(route('tpo.shares.revoke',[$this->job,$this->share]))->assertRedirect();
        $this->get($this->gate.'/applicants')->assertNotFound();
        $this->get($this->gate.'/applicants.csv')->assertNotFound();
        $this->get($this->link)->assertNotFound();
    }

    public function test_expiry_and_inactive_company_block_access(): void
    {
        $this->invite();
        $this->unlock();
        $this->job->company->update(['is_active'=>false]);
        $this->get($this->gate.'/applicants')->assertNotFound();
        $this->job->company->update(['is_active'=>true]);
        $this->travel(14)->days();
        $this->get($this->link)->assertNotFound();
    }

    public function test_same_browser_does_not_reuse_grants_for_separate_invitations(): void
    {
        $this->invite();
        $this->unlock();
        $this->actingAs($this->tpo)->post($this->manage, ['recipient'=>'another@company.test'])
            ->assertRedirect()->assertSessionHasNoErrors();
        Auth::logout();
        $second = DriveShare::latest('id')->firstOrFail();
        $this->get(Mail::sent(DriveAccess::class)->last()->link)->assertRedirect();
        $this->get(route('share.csv', $second->reference))->assertForbidden();
        $this->get($this->gate.'/applicants')->assertOk();
        $this->post($this->gate.'/leave')->assertOk();
        $this->get($this->gate.'/applicants')->assertNotFound();
    }

    public function test_new_primary_resume_cannot_inherit_clearance_or_application_consent(): void
    {
        $this->olderConsent();
        $this->invite(true);
        $this->unlock();
        $first = $this->applicant->student->documents()->where('is_primary',true)->firstOrFail();
        $review = $this->manage.'/review/'.$this->applicant->id.'/'.$first->uuid;
        $this->actingAs($this->tpo)->post($review, ['action'=>'clear','checked'=>1])->assertSessionHasNoErrors();
        Auth::logout();
        $this->get($this->gate.'/applicants')->assertSee('Download résumé');
        $next = $first->replicate();
        $first->update(['status'=>'SUPERSEDED','is_primary'=>false]);
        $next->uuid = (string) \Illuminate\Support\Str::uuid();
        $next->path = 'r/replacement.pdf';
        $next->version = 2;
        $next->save();
        Storage::disk($next->disk)->put($next->path,'new private file');
        $this->get($this->gate.'/applicants')->assertOk()->assertDontSee('Download résumé');
        $this->applicant->update(['stage'=>'SHORTLISTED']);
        $this->get($this->gate.'/resume/'.$this->applicant->id)->assertNotFound();
    }
}
