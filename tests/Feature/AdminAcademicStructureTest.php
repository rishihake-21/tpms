<?php

namespace Tests\Feature;

use App\Enums\AdmissionType;
use App\Enums\Role;
use App\Models\Department;
use App\Models\Division;
use App\Models\MasterListEntry;
use App\Models\Program;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\MasterListImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Tests\Support\CreatesTpmsFixtures;
use Tests\TestCase;

class AdminAcademicStructureTest extends TestCase
{
    use CreatesTpmsFixtures, RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpTpms();

        $this->admin = User::create([
            'name' => 'System Admin',
            'email' => 'admin-structure@college.test',
            'password' => 'Password123',
            'role' => Role::SYSTEM_ADMIN,
            'is_active' => true,
        ]);

        Sanctum::actingAs($this->admin);
    }

    public function test_department_codes_are_unique_per_programme_not_globally(): void
    {
        // The hierarchy migration pre-seeds the standard programme catalogue.
        $integrated = Program::query()->where('code', 'IBTECH')->firstOrFail();

        $this->postJson("/api/admin/programs/{$integrated->id}/departments", [
            'name' => 'Computer Science',
            'code' => 'CSE',
        ])->assertCreated()
            ->assertJsonPath('data.program.code', 'IBTECH')
            ->assertJsonPath('data.code', 'CSE');

        $this->postJson("/api/admin/programs/{$integrated->id}/departments", [
            'name' => 'Computer Science and Computing',
            'code' => 'CSE',
        ])->assertUnprocessable();

        $this->assertSame(2, Department::query()->where('code', 'CSE')->count());
    }

    public function test_division_codes_are_unique_within_each_department(): void
    {
        $cseDivision = $this->postJson("/api/admin/departments/{$this->cse->id}/divisions", [
            'name' => 'SY CSE-A',
            'code' => 'COMMON-A',
        ])->assertCreated()->json('data.id');

        $mechDivision = $this->postJson("/api/admin/departments/{$this->mech->id}/divisions", [
            'name' => 'SY Mechanical-A',
            'code' => 'COMMON-A',
        ])->assertCreated()->json('data.id');

        $this->assertNotSame($cseDivision, $mechDivision);
        $this->postJson("/api/admin/departments/{$this->cse->id}/divisions", [
            'name' => 'Another CSE A',
            'code' => 'COMMON-A',
        ])->assertUnprocessable();

        $this->assertSame(2, Division::query()->where('code', 'COMMON-A')->count());
    }

    public function test_dashboard_links_real_gaps_to_filtered_work_and_only_shows_safe_updates(): void
    {
        $student = $this->makeStudent('PRIVATE-STUDENT');
        $unclaimed = MasterListEntry::findOrFail($student->master_list_id)->replicate();
        $unclaimed->forceFill([
            'university_id' => 'PRIVATE-ROSTER-ID', 'institutional_email' => 'private@example.test',
            'claimed_at' => null, 'import_batch' => 'Engineering intake',
        ])->save();
        $this->postJson('/api/admin/coordinators', [
            'name' => 'Coordinator', 'department_id' => $this->cse->id,
            'email' => 'coord-activity@college.test', 'password' => 'StrongPass1234',
        ])->assertCreated();
        app(AuditLogger::class)->record('student.master_list_sync', $student, $student->id, null,
            ['code' => 'PRIVATE-AUDIT-CODE'], $this->admin);
        app(AuditLogger::class)->record('program.semester_advanced', $this->cse->program, null,
            ['current_semester' => 2], ['current_semester' => 3], $this->admin,
            ['graduation_year' => 2029, 'master_list_ids' => [$student->master_list_id]]);

        $this->actingAs($this->admin, 'web')->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('sanjivani-campus.jpg')
            ->assertSee('What to do next')
            ->assertSee('Work in progress')
            ->assertSee('Programme overview')
            ->assertSee('Recent updates')
            ->assertSee('href="#unassigned"', false)
            ->assertSee('Follow up on 1 pending registration')
            ->assertSee('href="#pending"', false)
            ->assertSee('Roster updated · Engineering intake')
            ->assertSee('Coordinator account created')
            ->assertSee('Semester advanced · Class of 2029')
            ->assertDontSee('PRIVATE-STUDENT')
            ->assertDontSee('PRIVATE-ROSTER-ID')
            ->assertDontSee('PRIVATE-AUDIT-CODE')
            ->assertDontSee('coord-activity@college.test')
            ->assertDontSee('master_list_ids')
            ->assertViewHas('metrics', fn ($m) => $m['covered'] === 1 && $m['with_roster'] === 1
                && $m['roster_claimed'] === 1 && $m['roster_total'] === 2);
    }

    public function test_dashboard_ignores_inactive_departments_and_changes_the_next_steps_as_work_is_completed(): void
    {
        Program::where('id', '!=', $this->cse->program_id)->update(['is_active' => false]);
        Department::where('id', '!=', $this->cse->id)->update(['is_active' => false]);
        $this->actingAs($this->admin, 'web')->get(route('admin.dashboard'))
            ->assertOk()->assertSee('Import the first student roster')
            ->assertSee('href="#unassigned"', false)
            ->assertViewHas('metrics', fn ($m) => $m['departments_active'] === 1 && $m['roster_total'] === 0);

        $this->makeStudent();
        Sanctum::actingAs($this->admin);
        $this->postJson('/api/admin/coordinators', [
            'name' => 'Coordinator', 'department_id' => $this->cse->id,
            'email' => 'coord-setup@college.test', 'password' => 'StrongPass1234',
        ])->assertCreated();

        $this->actingAs($this->admin, 'web')->get(route('admin.dashboard'))
            ->assertOk()->assertSee('Review semester changes')
            ->assertDontSee('href="#unassigned"', false)
            ->assertDontSee('href="#pending"', false)
            ->assertDontSee('href="#no-roster"', false)
            ->assertDontSee('Import the first student roster');
    }

    public function test_dashboard_starts_with_programme_setup_when_there_is_no_active_structure(): void
    {
        Department::query()->update(['is_active' => false]);
        Program::query()->update(['is_active' => false]);
        $this->actingAs($this->admin, 'web')->get(route('admin.dashboard'))
            ->assertOk()->assertSee('Set up a programme')
            ->assertSee('No departments yet')->assertSee('No roster yet')
            ->assertDontSee('href="#unassigned"', false)
            ->assertDontSee('Import the first student roster');
    }

    public function test_admin_dashboard_renders_and_deactivating_coordinator_revokes_web_sessions(): void
    {
        $this->actingAs($this->admin, 'web')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Academic structure')
            ->assertSee('Choose programme duration')
            ->assertSee('Advance semester')
            ->assertSee('admin-semesters.js');

        Sanctum::actingAs($this->admin);
        $created = $this->postJson('/api/admin/coordinators', [
            'name' => 'Dept Coordinator',
            'email' => 'coord-session@college.test',
            'password' => 'StrongPass1234',
            'department_id' => $this->cse->id,
        ])->assertCreated()->json('data');

        $userId = User::query()->where('email', 'coord-session@college.test')->value('id');
        DB::table('sessions')->insert([
            'id' => 'test-coord-session-id',
            'user_id' => $userId,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => base64_encode('test'),
            'last_activity' => time(),
        ]);

        $this->postJson("/api/admin/coordinators/{$created['id']}/deactivate", ['reason' => 'Transferred'])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseMissing('sessions', ['user_id' => $userId]);
    }

    public function test_programmes_support_distinct_semester_counts_and_prevent_lowering_below_existing_students(): void
    {
        $seeded = Program::query()->pluck('total_semesters', 'code')->all();
        $this->assertSame(8, $seeded['BTECH'] ?? null);
        $this->assertSame(6, $seeded['BBA'] ?? null);
        $this->assertSame(4, $seeded['MBA'] ?? null);
        $this->assertSame(4, $seeded['MTECH'] ?? null);
        $this->assertSame(10, $seeded['IBTECH'] ?? null);
        $this->assertSame(10, $seeded['IMTECH'] ?? null);

        $created = $this->postJson('/api/admin/programs', [
            'name' => 'Bachelor of Computer Applications',
            'code' => 'BCA',
            'total_semesters' => 6,
        ])->assertCreated()
            ->assertJsonPath('data.total_semesters', 6)
            ->json('data');

        $this->patchJson("/api/admin/programs/{$created['id']}", [
            'total_semesters' => 4,
        ])->assertOk()
            ->assertJsonPath('data.total_semesters', 4)
            ->assertJsonPath('data.name', 'Bachelor of Computer Applications')
            ->assertJsonPath('data.code', 'BCA');

        $this->patchJson("/api/admin/programs/{$created['id']}", [])->assertUnprocessable();
        $this->patchJson("/api/admin/programs/{$created['id']}", ['name' => ''])->assertUnprocessable();
        $this->patchJson("/api/admin/programs/{$created['id']}", ['code' => ' bca2 '])
            ->assertOk()->assertJsonPath('data.code', 'BCA2')->assertJsonPath('data.total_semesters', 4);

        $this->makeStudent('SEM7-001', AdmissionType::REGULAR, 7, $this->cse);
        $btech = Program::query()->where('code', 'BTECH')->firstOrFail();

        $this->patchJson("/api/admin/programs/{$btech->id}", [
            'total_semesters' => 6,
        ])->assertStatus(409);
    }

    public function test_programme_duration_and_department_transfer_respect_semester_limits(): void
    {
        foreach ([0, 13, 1.5] as $invalid) {
            $this->postJson('/api/admin/programs', [
                'name' => 'Short course', 'code' => 'SHORT', 'total_semesters' => $invalid,
            ])->assertUnprocessable()->assertJsonValidationErrors('total_semesters');
        }
        $short = $this->postJson('/api/admin/programs', [
            'name' => 'Short course', 'code' => 'short', 'total_semesters' => 1,
        ])->assertCreated()->assertJsonPath('data.code', 'SHORT')->json('data.id');
        $this->makeStudent();
        $this->patchJson("/api/admin/departments/{$this->cse->id}", [
            'program_id' => $short, 'code' => 'CSE', 'name' => 'Computer Science',
        ])->assertConflict();
        $this->assertSame($this->cse->program_id, $this->cse->fresh()->program_id);
    }

    public function test_semester_advance_syncs_only_the_reviewed_batch_and_is_audited(): void
    {
        $student = $this->makeStudent('REG');
        $lateral = $this->makeStudent('LAT', AdmissionType::LATERAL);
        $otherDept = $this->makeStudent('ME', AdmissionType::REGULAR, 3, $this->mech);
        $otherSemester = $this->makeStudent('NEXT', AdmissionType::REGULAR, 4);
        $locked = $this->makeStudent('LOCK');
        $locked->forceFill(['profile_locked_at' => now()])->save();
        $mismatch = $this->makeStudent('MISMATCH');
        $mismatch->forceFill(['current_semester' => 4])->save();
        $unclaimed = MasterListEntry::findOrFail($student->master_list_id)->replicate();
        $unclaimed->forceFill([
            'university_id' => 'NEW', 'institutional_email' => 'new@college.test', 'claimed_at' => null,
        ])->save();
        $otherYear = $unclaimed->replicate();
        $otherYear->forceFill([
            'university_id' => 'OTHER', 'institutional_email' => 'other@college.test', 'graduation_year' => 2030,
        ])->save();

        $url = "/api/admin/programs/{$this->cse->program_id}/semesters";
        $rows = $this->getJson($url.'?department_id='.$this->cse->id)->assertOk()
            ->assertJsonCount(3, 'data')->assertJsonMissingPath('data.0.ids')->json('data');
        $batch = collect($rows)->firstWhere('total', 5);
        $this->assertSame(3, $batch['eligible']);
        $this->assertSame(2, $batch['registered']);
        $this->assertSame(1, $batch['unclaimed']);
        $this->assertSame(1, $batch['locked']);
        $this->assertSame(1, $batch['inconsistent']);
        $body = [
            'department_id' => $this->cse->id, 'graduation_year' => 2029,
            'current_semester' => 3, 'preview' => $batch['preview'],
        ];
        $this->postJson($url.'/advance', $body + ['next_semester' => 6])->assertUnprocessable();
        $this->postJson($url.'/advance', $body)->assertOk()->assertJsonPath('data.advanced', 3);
        $this->postJson($url.'/advance', $body)->assertConflict();

        foreach ([$student, $lateral] as $record) {
            $this->assertSame(4, $record->fresh()->current_semester);
            $this->assertDatabaseHas('student_master_list', ['id' => $record->master_list_id, 'current_semester' => 4]);
        }
        $this->assertSame(4, $unclaimed->fresh()->current_semester);
        $this->assertSame(3, $otherYear->fresh()->current_semester);
        $this->assertSame(3, $otherDept->fresh()->current_semester);
        $this->assertSame(4, $otherSemester->fresh()->current_semester);
        $this->assertSame(3, $locked->fresh()->current_semester);
        $this->assertDatabaseHas('student_master_list', ['id' => $mismatch->master_list_id, 'current_semester' => 3]);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $this->admin->id, 'action' => 'program.semester_advanced', 'subject_id' => $this->cse->program_id,
        ]);
    }

    public function test_programme_wide_advance_requires_a_fresh_preview_and_stops_at_the_final_semester(): void
    {
        $program = $this->cse->program;
        $program->update(['total_semesters' => 10]);
        $url = "/api/admin/programs/{$program->id}/semesters";
        $first = $this->makeStudent('FIRST', AdmissionType::REGULAR, 9);
        $body = ['graduation_year' => 2029, 'current_semester' => 9];
        $preview = $this->getJson($url)->assertOk()->json('data.0.preview');
        $second = $this->makeStudent('SECOND', AdmissionType::REGULAR, 9, $this->mech);
        $this->postJson($url.'/advance', $body + ['preview' => $preview])->assertConflict();
        $this->assertSame(9, $first->fresh()->current_semester);

        $preview = $this->getJson($url)->assertOk()->json('data.0.preview');
        $this->postJson($url.'/advance', $body + ['preview' => $preview])->assertOk()->assertJsonPath('data.advanced', 2);
        $this->assertSame(10, $second->fresh()->current_semester);
        $preview = $this->getJson($url)->assertJsonPath('data.0.next_semester', null)
            ->assertJsonPath('data.0.eligible', 0)->json('data.0.preview');
        $this->postJson($url.'/advance', [
            'current_semester' => 10, 'graduation_year' => 2029, 'preview' => $preview,
        ])->assertConflict();
        $this->assertSame(10, $first->fresh()->current_semester);
    }

    public function test_semester_workflow_is_limited_to_system_admins_and_active_departments(): void
    {
        $url = "/api/admin/programs/{$this->cse->program_id}/semesters";
        $this->mech->update(['is_active' => false]);
        $this->getJson($url.'?department_id='.$this->mech->id)->assertUnprocessable();
        Sanctum::actingAs($this->makeCoordinator());
        $this->getJson($url)->assertForbidden();
        $this->postJson($url.'/advance', [])->assertForbidden();
    }

    public function test_master_list_importer_enforces_each_programmes_total_semesters(): void
    {
        $ibtech = Program::query()->where('code', 'IBTECH')->firstOrFail();
        $ibtechDept = Department::create(['name' => 'Integrated CSE', 'code' => 'ICSE', 'program_id' => $ibtech->id]);
        Division::create(['department_id' => $ibtechDept->id, 'name' => 'ICSE A', 'code' => 'ICSE-A']);

        $mba = Program::query()->where('code', 'MBA')->firstOrFail();
        $mbaDept = Department::create(['name' => 'Management', 'code' => 'MGMT', 'program_id' => $mba->id]);
        Division::create(['department_id' => $mbaDept->id, 'name' => 'MBA A', 'code' => 'MBA-A']);

        $importer = app(MasterListImporter::class);

        $validPath = $this->writeTempCsv([
            'university_id,full_name,institutional_email,program_code,department_code,division_code,admission_type,admission_year,graduation_year,current_semester',
            'IBT2022001,Integrated Student,ibt2022001@college.test,IBTECH,ICSE,ICSE-A,REGULAR,2022,2027,9',
        ]);
        try {
            $result = $importer->import($validPath, 'sem-test-ok');
            $this->assertSame(1, $result['created']);
            $this->assertDatabaseHas('student_master_list', [
                'university_id' => 'IBT2022001',
                'current_semester' => 9,
            ]);
        } finally {
            @unlink($validPath);
        }

        $invalidMbaPath = $this->writeTempCsv([
            'university_id,full_name,institutional_email,program_code,department_code,division_code,admission_type,admission_year,graduation_year,current_semester',
            'MBA2025001,MBA Student,mba2025001@college.test,MBA,MGMT,MBA-A,REGULAR,2025,2027,5',
        ]);
        try {
            $this->expectException(ValidationException::class);
            $importer->import($invalidMbaPath, 'sem-test-mba-fail');
        } finally {
            @unlink($invalidMbaPath);
        }
    }

    public function test_roster_import_requires_an_institutional_email_on_every_row(): void
    {
        $path = $this->writeTempCsv([
            'university_id,full_name,institutional_email,department_code,branch_code,admission_type,admission_year,graduation_year,current_semester',
            'NOMAIL001,No Mail,,CSE,CSE,REGULAR,2025,2029,3',
        ]);

        try {
            app(MasterListImporter::class)->import($path, 'no-email');
            $this->fail('A row without an institutional email was imported.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('institutional email field is required', json_encode($e->errors()));
        } finally {
            @unlink($path);
        }

        $this->assertDatabaseMissing('student_master_list', ['university_id' => 'NOMAIL001']);
    }

    public function test_legacy_branch_code_reimport_preserves_division_when_department_is_unchanged(): void
    {
        $assignedDivision = Division::create([
            'department_id' => $this->cse->id,
            'name' => 'SY CSE-B',
            'code' => 'SYCSE-B',
        ]);

        $student = $this->makeStudent('LEG2026001', AdmissionType::REGULAR, 4, $this->cse);
        $student->forceFill(['division_id' => $assignedDivision->id])->save();
        DB::table('student_master_list')
            ->where('id', $student->master_list_id)
            ->update(['division_id' => $assignedDivision->id]);

        $importer = app(MasterListImporter::class);

        // Re-importing a legacy branch_code-only CSV in the same department keeps SYCSE-B.
        $sameDeptCsv = $this->writeTempCsv([
            'university_id,full_name,institutional_email,department_code,branch_code,admission_type,admission_year,graduation_year,current_semester',
            'LEG2026001,Student LEG2026001,leg2026001@college.test,CSE,CSE-B,REGULAR,2026,2029,5',
        ]);
        try {
            $importer->import($sameDeptCsv, 'legacy-rollover');
        } finally {
            @unlink($sameDeptCsv);
        }

        $this->assertSame(5, (int) $student->fresh()->current_semester);
        $this->assertSame($assignedDivision->id, (int) $student->fresh()->division_id);
        $this->assertDatabaseHas('student_master_list', [
            'university_id' => 'LEG2026001',
            'division_id' => $assignedDivision->id,
            'current_semester' => 5,
        ]);

        // Moving the student to a different department via legacy CSV updates the division to the new department.
        $otherDeptCsv = $this->writeTempCsv([
            'university_id,full_name,institutional_email,department_code,branch_code,admission_type,admission_year,graduation_year,current_semester',
            'LEG2026001,Student LEG2026001,leg2026001@college.test,ME,ME-B,REGULAR,2026,2029,5',
        ]);
        try {
            $importer->import($otherDeptCsv, 'legacy-dept-transfer');
        } finally {
            @unlink($otherDeptCsv);
        }

        $this->assertSame($this->mech->id, (int) $student->fresh()->department_id);
        $this->assertSame($this->mechDivision->id, (int) $student->fresh()->division_id);
    }

    private function writeTempCsv(array $lines): string
    {
        $path = tempnam(sys_get_temp_dir(), 'tpms_sem_');
        file_put_contents($path, implode("\n", $lines) . "\n");

        return $path;
    }
}
