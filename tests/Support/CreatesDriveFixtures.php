<?php

namespace Tests\Support;

use App\Enums\AcademicLevel;
use App\Enums\Role;
use App\Models\AcademicRecord;
use App\Models\Company;
use App\Models\Document;
use App\Models\DriveEligibility;
use App\Models\PlacementDrive;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Str;

trait CreatesDriveFixtures
{
    use CreatesTpmsFixtures;

    private User $tpo;

    private function setUpDrives(): void
    {
        $this->setUpTpms();
        $this->tpo = User::create(['name' => 'TPO', 'email' => 'tpo@college.test', 'password' => 'Password123', 'role' => Role::TPO, 'is_active' => true]);
    }

    // ---- fixtures ---------------------------------------------------------------------------------

    private function consentPayload(): array
    {
        return [
            'declarations' => [
                'eligibility' => true,
                'accuracy' => true,
                'sharing' => true,
            ],
        ];
    }

    private function verified(Student $s, string $level, ?int $semester, array $values): AcademicRecord
    {
        $doc = Document::create([
            'uuid' => (string) Str::uuid(), 'student_id' => $s->id, 'document_type' => AcademicLevel::from($level)->documentType()->value,
            'version' => 1, 'disk' => 'tpms_test', 'path' => 't/'.Str::uuid().'.pdf', 'original_name' => 'm.pdf',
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
            'path' => 'r/'.Str::uuid().'.pdf', 'original_name' => 'cv.pdf', 'mime_type' => 'application/pdf', 'size_bytes' => 10,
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
        $company = Company::create(['name' => 'Acme '.uniqid(), 'created_by' => $this->tpo->id]);
        $drive = PlacementDrive::create(array_merge([
            'company_id' => $company->id, 'title' => 'Software Engineer', 'graduation_year' => 2029, 'ctc_lpa' => 6,
            'status' => 'PUBLISHED', 'published_at' => now(), 'application_deadline' => now()->addWeek(), 'created_by' => $this->tpo->id,
        ], $override));
        DriveEligibility::create(['drive_id' => $drive->id] + $eligibility);
        $drive->branches()->attach(collect($branches ?? [$this->cseBranch])->pluck('id')->all());

        return $drive;
    }
}
