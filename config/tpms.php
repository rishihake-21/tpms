<?php

return [
    // Display and form-input timezone for campus schedules and deadlines; timestamps are stored in UTC.
    'timezone' => env('TPMS_TIMEZONE', 'Asia/Kolkata'),

    // Optional date (YYYY-MM-DD in tpms.timezone) through end-of-day during which the immediately
    // preceding semester (current_semester - 1) is not yet required to apply after a semester rollover.
    'result_grace_until' => env('TPMS_RESULT_GRACE_UNTIL'),

    'interview_reminder_minutes' => (int) env('TPMS_INTERVIEW_REMINDER_MINUTES', 60),
    'verification_priority_hours' => (int) env('TPMS_VERIFICATION_PRIORITY_HOURS', 72),
    'scan_uploads' => env('TPMS_SCAN_UPLOADS', env('APP_ENV', 'production') !== 'local'),
    'clamav_binary' => env('TPMS_CLAMAV_BINARY', 'clamscan'),

    'documents' => [
        // Which filesystem disk holds the uploaded files. Must be a PRIVATE disk.
        // 'tpms_local' = server disk (development / single server)
        // 'tpms_s3'    = S3 / MinIO / any S3-compatible object storage (production)
        'disk' => env('TPMS_DOCUMENT_DISK', 'tpms_local'),

        'max_kb' => (int) env('TPMS_DOCUMENT_MAX_KB', 5120),

        // Checked against the file CONTENT (finfo), not the client-supplied name or header.
        'allowed_mimes' => ['application/pdf', 'image/jpeg', 'image/png'],
        'allowed_extensions' => ['pdf', 'jpg', 'jpeg', 'png'],
    ],

    // Roles whose access to someone else's document is written to the audit log.
    'audit_document_views_for' => ['tp_coordinator', 'tpo', 'hod', 'recruiter'],

    'recruiter' => [
        // A recruiter sees a student's phone and personal e-mail only once the company has moved them
        // past the first screen. APPLIED and REJECTED applicants stay anonymous to the company.
        'contact_visible_stages' => ['SHORTLISTED', 'APTITUDE', 'TECHNICAL', 'HR', 'SELECTED', 'OFFER_RECEIVED', 'PLACED'],

        // A resume normally carries the same phone and e-mail, so by default it follows the contact rule.
        // Add 'APPLIED' here if recruiters must read resumes to shortlist (students consent to this when applying).
        'resume_visible_stages' => ['SHORTLISTED', 'APTITUDE', 'TECHNICAL', 'HR', 'SELECTED', 'OFFER_RECEIVED', 'PLACED'],

        // Drive states whose applicants a recruiter may see (never DRAFT or CANCELLED).
        'visible_drive_statuses' => ['PUBLISHED', 'CLOSED'],
    ],
];
