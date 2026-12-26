<?php

namespace App\Services\Coordinator;

use App\Enums\DocumentType;
use App\Http\Resources\AcademicRecordResource;
use App\Http\Resources\DocumentResource;
use App\Http\Resources\ExperienceResource;
use App\Models\AcademicRecord;
use App\Models\Document;
use App\Models\Experience;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Read model behind the coordinator verification queue (GET /api/coordinator/verification-queue):
 * everything in this coordinator's department that is waiting for a decision (blocking deadlines first, then oldest submissions).
 */
class VerificationQueueService
{
    public function __construct(private VerificationPriority $priority)
    {
    }

    public function queue(Request $request): array
    {
        $request->validate(['graduation_year' => ['sometimes', 'integer', 'between:2000,2100']]);
        $inDept = fn (Builder $q) => $q->where('department_id', (int) $request->user()->department_id)
            ->when($request->filled('graduation_year'), fn ($s) => $s->where('graduation_year', $request->integer('graduation_year')));
        $studentCols = 'student:id,university_id,full_name,current_semester';

        [$academicPriority, $resumePriority] = $this->priority->forDepartment(
            (int) $request->user()->department_id,
            $request->filled('graduation_year') ? $request->integer('graduation_year') : null,
        );

        $academic = $this->priority->order(
            AcademicRecord::query()->pendingReview()->whereHas('student', $inDept), $academicPriority, 'submitted_at'
        )->with([$studentCols, 'document', 'supersedes'])->limit(100)->get()
            ->map(fn (AcademicRecord $r) => (new AcademicRecordResource($r))->toArray($request) + [
                'priority_drive' => $academicPriority[$r->id] ?? null,
                'student' => $r->student->only(['id', 'university_id', 'full_name']),
                // for a revision: the currently verified values to compare against
                'previous_verified' => $r->supersedes ? (new AcademicRecordResource($r->supersedes))->toArray($request) : null,
            ]);

        $experiences = Experience::query()->pendingReview()->whereHas('student', $inDept)
            ->with([$studentCols, 'certificate', 'supersedes'])->orderBy('submitted_at')->orderBy('id')->limit(100)->get()
            ->map(fn (Experience $e) => (new ExperienceResource($e))->toArray($request) + [
                'student' => $e->student->only(['id', 'university_id', 'full_name']),
                'previous_verified' => $e->supersedes ? (new ExperienceResource($e->supersedes))->toArray($request) : null,
            ]);

        $pendingDocuments = Document::query()->where('status', 'PENDING')
            ->whereIn('document_type', DocumentType::standaloneValues())
            ->whereHas('student', $inDept)->with($studentCols);
        $documents = $this->priority->order($pendingDocuments, $resumePriority, 'created_at')->limit(100)->get()
            ->map(fn (Document $d) => (new DocumentResource($d))->toArray($request) + [
                'priority_drive' => $resumePriority[$d->id] ?? null,
                'student' => $d->student->only(['id', 'university_id', 'full_name']),
            ]);

        return [
            'academic_records' => $academic,
            'experiences' => $experiences,
            'documents' => $documents,
        ];
    }
}
