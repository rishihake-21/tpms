<?php

use App\Http\Controllers\Student;
use App\Http\Controllers\Tpo;
use Illuminate\Support\Facades\Route;

/*
| Required by routes/api.php, so it is mounted on /api behind auth:sanctum.
*/

// ---- TPO ------------------------------------------------------------------------------------------
Route::middleware('role:tpo')->prefix('tpo')->group(function () {
    // university-wide student directory
    Route::get('students', [Tpo\StudentDirectoryController::class, 'index']);
    Route::get('students/{id}', [Tpo\StudentDirectoryController::class, 'show'])->whereNumber('id');

    // companies
    Route::get('companies', [Tpo\CompanyController::class, 'index']);
    Route::post('companies', [Tpo\CompanyController::class, 'store']);
    Route::get('companies/{id}', [Tpo\CompanyController::class, 'show'])->whereNumber('id');
    Route::patch('companies/{id}', [Tpo\CompanyController::class, 'update'])->whereNumber('id');

    // recruiter logins (what a company's recruiter may see is set by their company)
    Route::get('recruiters', [Tpo\RecruiterController::class, 'index']);
    Route::post('recruiters', [Tpo\RecruiterController::class, 'store']);
    Route::patch('recruiters/{recruiter}', [Tpo\RecruiterController::class, 'update'])->whereNumber('recruiter');
    Route::post('recruiters/{recruiter}/deactivate', [Tpo\RecruiterController::class, 'deactivate'])->whereNumber('recruiter');
    Route::post('recruiters/{recruiter}/reactivate', [Tpo\RecruiterController::class, 'reactivate'])->whereNumber('recruiter');

    // drives
    Route::get('drives', [Tpo\DriveController::class, 'index']);
    Route::post('drives', [Tpo\DriveController::class, 'store']);
    Route::get('drives/{id}', [Tpo\DriveController::class, 'show'])->whereNumber('id');
    Route::patch('drives/{id}', [Tpo\DriveController::class, 'update'])->whereNumber('id');
    Route::delete('drives/{id}', [Tpo\DriveController::class, 'destroy'])->whereNumber('id');
    Route::post('drives/{id}/publish', [Tpo\DriveController::class, 'publish'])->whereNumber('id');
    Route::post('drives/{id}/close', [Tpo\DriveController::class, 'close'])->whereNumber('id');
    Route::post('drives/{id}/cancel', [Tpo\DriveController::class, 'cancel'])->whereNumber('id');

    // eligible students
    Route::get('drives/{id}/eligible-students', [Tpo\DriveEligibilityController::class, 'students'])->whereNumber('id');
    Route::get('drives/{id}/eligibility-summary', [Tpo\DriveEligibilityController::class, 'summary'])->whereNumber('id');

    // applications and recruitment rounds
    Route::get('applications', [Tpo\ApplicationController::class, 'index']);
    Route::get('applications/{id}', [Tpo\ApplicationController::class, 'show'])->whereNumber('id');
    Route::post('applications/{id}/stage', [Tpo\ApplicationController::class, 'changeStage'])->whereNumber('id');
    Route::post('applications/{id}/offer', [Tpo\ApplicationController::class, 'recordOffer'])->whereNumber('id');
    Route::post('drives/{driveId}/applications/bulk-stage', [Tpo\ApplicationController::class, 'bulkChangeStage'])->whereNumber('driveId');

    // Interview scheduling
    Route::get('drives/{driveId}/interviews', [Tpo\InterviewController::class, 'index'])->whereNumber('driveId');
    Route::post('drives/{driveId}/interviews/preview', [Tpo\InterviewController::class, 'preview'])->whereNumber('driveId');
    Route::post('drives/{driveId}/interviews', [Tpo\InterviewController::class, 'store'])->whereNumber('driveId');
    Route::patch('interviews/{id}', [Tpo\InterviewController::class, 'update'])->whereNumber('id');
    Route::post('interviews/{id}/cancel', [Tpo\InterviewController::class, 'cancel'])->whereNumber('id');

    // campus offer policy
    Route::get('placement-policy', [Tpo\PlacementPolicyController::class, 'show']);
    Route::put('placement-policy', [Tpo\PlacementPolicyController::class, 'update']);
    Route::post('placement-policy/preview', [Tpo\PlacementPolicyController::class, 'preview']);

    // official placements
    Route::get('placements', [Tpo\PlacementController::class, 'index']);
    Route::post('placements', [Tpo\PlacementController::class, 'store']);
    Route::patch('placements/{id}', [Tpo\PlacementController::class, 'update'])->whereNumber('id');
    Route::post('placements/{id}/verify', [Tpo\PlacementController::class, 'verify'])->whereNumber('id');
    Route::post('placements/{id}/decline', [Tpo\PlacementController::class, 'decline'])->whereNumber('id');

    // statistics and reports
    Route::get('dashboard', [Tpo\DashboardController::class, 'dashboard']);
    Route::get('reports/departments', [Tpo\DashboardController::class, 'departments']);
    Route::get('reports/branches', [Tpo\DashboardController::class, 'branches']);
    Route::get('reports/divisions', [Tpo\DashboardController::class, 'divisions']);
    Route::get('reports/companies', [Tpo\DashboardController::class, 'companies']);
    Route::get('reports/students.csv', [Tpo\ReportController::class, 'students']);
    Route::get('reports/placements.csv', [Tpo\ReportController::class, 'placements']);
});

// ---- Student: drives, applications, own placements ------------------------------------------------------
Route::middleware('role:student')->prefix('student')->group(function () {
    Route::get('profile', [Student\ProfileController::class, 'show']);
    Route::patch('profile', [Student\ProfileController::class, 'update']);

    Route::get('academic-records', [Student\AcademicRecordController::class, 'index']);
    Route::post('academic-records', [Student\AcademicRecordController::class, 'store']);
    Route::get('academic-records/{id}', [Student\AcademicRecordController::class, 'show'])->whereNumber('id');
    Route::patch('academic-records/{id}', [Student\AcademicRecordController::class, 'update'])->whereNumber('id');
    Route::delete('academic-records/{id}', [Student\AcademicRecordController::class, 'destroy'])->whereNumber('id');
    Route::post('academic-records/{id}/document', [Student\AcademicRecordController::class, 'attachDocument'])->whereNumber('id');
    Route::post('academic-records/{id}/submit', [Student\AcademicRecordController::class, 'submit'])->whereNumber('id');

    Route::get('experiences', [Student\ExperienceController::class, 'index']);
    Route::post('experiences', [Student\ExperienceController::class, 'store']);
    Route::patch('experiences/{id}', [Student\ExperienceController::class, 'update'])->whereNumber('id');
    Route::delete('experiences/{id}', [Student\ExperienceController::class, 'destroy'])->whereNumber('id');
    Route::post('experiences/{id}/certificate', [Student\ExperienceController::class, 'attachCertificate'])->whereNumber('id');
    Route::post('experiences/{id}/submit', [Student\ExperienceController::class, 'submit'])->whereNumber('id');

    Route::get('documents', [Student\DocumentController::class, 'index']);
    Route::post('documents', [Student\DocumentController::class, 'store']);

    Route::get('notifications', [Student\NotificationController::class, 'index']);
    Route::post('notifications/{id}/read', [Student\NotificationController::class, 'markRead']);

    Route::get('drives', [Student\DriveController::class, 'index']);
    Route::get('drives/{id}', [Student\DriveController::class, 'show'])->whereNumber('id');
    Route::post('drives/{id}/apply', [Student\DriveController::class, 'apply'])->whereNumber('id')->middleware(['verified', 'throttle:20,1']);

    Route::get('interviews', [Student\InterviewController::class, 'index']);
    Route::get('applications', [Student\ApplicationController::class, 'index']);
    Route::post('applications/{id}/withdraw', [Student\ApplicationController::class, 'withdraw'])->whereNumber('id');

    Route::get('placements', [Student\PlacementController::class, 'index']);
});
