<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Document;
use App\Models\PlacementDrive;
use Illuminate\Database\Eloquent\Builder;

class SharedApplicants
{
    // From this consent version the student agreed that the résumé, with whatever contact details are
    // written in it, may reach the company before shortlisting.
    public const FULL_RESUME_CONSENT = 3;

    // Both the HTML page and every download start with the same consent and drive boundary.
    public function eligible(PlacementDrive $drive): Builder
    {
        return Application::query()->where('drive_id', $drive->id)
            ->whereNotIn('stage', ['WITHDRAWN', 'REJECTED'])
            ->whereNotNull('data_snapshot->consent->accepted_at')
            ->whereJsonContains('data_snapshot->consent', [
                'company_id' => $drive->company_id, 'declarations' => ['sharing' => true],
            ])->whereHas('student.user', fn ($q) => $q->where('is_active', true));
    }

    public function applicants(PlacementDrive $drive): Builder
    {
        return $this->eligible($drive)->with(['student.department:id,code'])->orderBy('id');
    }

    public function contactAllowed(Application $application): bool
    {
        return $application->stage->value !== 'APPLIED'
            && in_array($application->stage->value, config('tpms.recruiter.contact_visible_stages'), true);
    }

    public function row(Application $application): array
    {
        $student = $application->student;
        $contact = $this->contactAllowed($application);

        return [
            'Application ID' => $application->id,
            'Name' => $student->full_name,
            'Department' => $student->department?->code,
            'Graduation year' => $student->graduation_year,
            'Verified CGPA at application' => data_get($application->data_snapshot, 'verified_academics.cgpa'),
            'Stage' => $application->stage->value,
            'Personal email' => $contact ? $student->personal_email : null,
            'Phone' => $contact ? $student->phone : null,
        ];
    }

    // A new upload cannot inherit another file's review or a past application's consent.
    public function resumes(PlacementDrive $drive): Builder
    {
        return Document::query()
            ->join('applications as a', 'a.student_id', '=', 'documents.student_id')
            ->whereIn('a.id', $this->eligible($drive)->select('applications.id'))
            ->where('documents.document_type', 'RESUME')->where('documents.status', 'APPROVED')
            ->where('documents.is_primary', true)
            ->whereRaw("((a.data_snapshot->>'resume_uuid') = documents.uuid::text
                OR (a.data_snapshot->'consent'->>'version' = '1'
                    AND a.data_snapshot->>'resume_uuid' IS NULL AND documents.reviewed_at <= a.applied_at))")
            ->leftJoin('drive_resume_reviews as review', function ($join) {
                $join->on('review.application_id', '=', 'a.id')->on('review.document_id', '=', 'documents.id');
            })
            ->select('documents.*', 'a.id as applicant', 'review.reviewed_at as cleared_at');
    }

    /** $file must come from resumes(), which carries the TPO's clearance for this application. */
    public function resumeAllowed(Application $application, Document $file): bool
    {
        return $file->cleared_at !== null
            || $this->contactAllowed($application)
            || (int) data_get($application->data_snapshot, 'consent.version') >= self::FULL_RESUME_CONSENT;
    }

    public function permittedResume(PlacementDrive $drive, Application $application): ?Document
    {
        $file = $this->resumes($drive)->where('a.id', $application->id)->first();

        return $file && $this->resumeAllowed($application, $file) ? $file : null;
    }
}
