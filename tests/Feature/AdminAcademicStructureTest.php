<?php

namespace Tests\Feature;

use App\Enums\AdmissionType;
use App\Enums\Role;
use App\Models\Department;
use App\Models\Division;
use App\Models\Program;
use App\Models\User;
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

    public function test_admin_dashboard_renders_and_deactivating_coordinator_revokes_web_sessions(): void
    {
        $this->actingAs($this->admin, 'web')
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Academic structure');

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
