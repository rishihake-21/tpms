<?php

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Http\Request;
use App\Http\Controllers\DocumentDownloadController;
use App\Http\Controllers\Web\AuthPageController;
use App\Http\Controllers\Web\CoordinatorPageController;
use App\Http\Controllers\Web\StudentPageController;
use App\Http\Controllers\Web\TpoPageController;
use App\Http\Controllers\Web\AdminPageController;
use App\Http\Controllers\Student\AcademicRecordController;
use App\Http\Controllers\Student\DocumentController;
use App\Http\Controllers\Student\ExperienceController;
use App\Http\Controllers\Student\NotificationController;
use App\Http\Controllers\Student\ProfileController;
use App\Services\ProfileCompletenessService;


/*
|--------------------------------------------------------------------------
| Root
|--------------------------------------------------------------------------
*/

Route::get('/', function () {
    if (!Auth::check()) {
        return redirect()->route('login');
    }

    return match (Auth::user()->role->value) {
        'student' => redirect()->route('student.dashboard'),
        'tp_coordinator' => redirect()->route('coordinator.dashboard'),
        'tpo' => redirect()->route('tpo.dashboard'),
        'system_admin' => redirect()->route('admin.dashboard'),
        'recruiter' => redirect()->route('recruiter.dashboard'),
        default => redirect()->route('login'),
    };
});


/*
|--------------------------------------------------------------------------
| Authentication
|--------------------------------------------------------------------------
*/

Route::get('/login', [AuthPageController::class, 'showLogin'])
    ->name('login')
    ->middleware('guest');


Route::post('/login', [AuthPageController::class, 'login'])
    ->name('login.post')
    ->middleware(['guest', 'throttle:auth-login']);


Route::get('/register', [AuthPageController::class, 'showRegister'])
    ->name('register')
    ->middleware('guest');


Route::post('/register', [AuthPageController::class, 'register'])
    ->name('register.post')
    ->middleware(['guest', 'throttle:auth-register']);


Route::post('/logout', [AuthPageController::class, 'logout'])
    ->name('logout')
    ->middleware('auth');


Route::get('/forgot-password', function () {
    return view('auth.forgot-password');
})->name('password.request')->middleware('guest');


Route::post('/forgot-password', function (Request $request) {
    $request->validate(['email' => ['required', 'email']]);

    return back()->with('status', 'Please contact your department T&P Coordinator, TPO, or System Administrator to reset your institutional password.');
})->name('password.email')->middleware(['guest', 'throttle:auth-login']);


/*
|--------------------------------------------------------------------------
| Document download (API path)
|--------------------------------------------------------------------------
|
| DocumentResource builds download_url from this name. auth:sanctum guards it
| because it is called by API clients (Bearer token) as well as the stateful
| SPA session. The portal's own copy lives at student.documents.download
| inside the student group below.
|
*/

Route::get('/api/documents/{document}/download', DocumentDownloadController::class)
    ->middleware('auth:sanctum')
    ->name('documents.download');


/*
|--------------------------------------------------------------------------
| Student Routes
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:student'])
    ->prefix('student')
    ->name('student.')
    ->group(function () {

        /*
        |--------------------------------------------------------------------------
        | Dashboard
        |--------------------------------------------------------------------------
        */

        Route::get('/dashboard', [StudentPageController::class, 'dashboard'])->name('dashboard');


        /*
        |--------------------------------------------------------------------------
        | Profile
        |--------------------------------------------------------------------------
        */

        Route::get('/profile', [StudentPageController::class, 'profile'])->name('profile');


        /*
        |--------------------------------------------------------------------------
        | Academic Records
        |--------------------------------------------------------------------------
        */

        Route::get('/academic', [StudentPageController::class, 'academic'])->name('academic');


        /*
        |--------------------------------------------------------------------------
        | Experience
        |--------------------------------------------------------------------------
        */

        Route::get('/experience', [StudentPageController::class, 'experience'])->name('experience');


        /*
        |--------------------------------------------------------------------------
        | Documents
        |--------------------------------------------------------------------------
        */

        Route::get('/documents', [StudentPageController::class, 'documents'])->name('documents');


        /*
        |--------------------------------------------------------------------------
        | Document download
        |--------------------------------------------------------------------------
        |
        | The only way to a stored file. Named twice on purpose: the portal uses
        | student.documents.download, while DocumentResource builds documents.download.
        |
        */

        Route::get('/documents/{document}/download', DocumentDownloadController::class)
            ->name('documents.download');


        /*
        |--------------------------------------------------------------------------
        | Notifications
        |--------------------------------------------------------------------------
        */

        Route::get('/notifications', [StudentPageController::class, 'notifications'])->name('notifications');


        /*
        |--------------------------------------------------------------------------
        | Write routes - the "/x/" convention
        |--------------------------------------------------------------------------
        |
        | Every portal write endpoint lives under an "/x/" prefix so it can never
        | be mistaken for the JSON API. These are the module's own API controllers
        | mounted again on the web session + CSRF, so validation, policies and the
        | 422/409/423 responses are the API's own. Reads and token clients keep
        | using /api/* with auth:sanctum.
        |
        */

        Route::prefix('x')->name('x.')->group(function () {

            Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update');

            Route::post('academic-records', [AcademicRecordController::class, 'store'])->name('academic.store');
            Route::patch('academic-records/{id}', [AcademicRecordController::class, 'update'])->whereNumber('id')->name('academic.update');
            Route::delete('academic-records/{id}', [AcademicRecordController::class, 'destroy'])->whereNumber('id')->name('academic.destroy');
            Route::post('academic-records/{id}/document', [AcademicRecordController::class, 'attachDocument'])->whereNumber('id')->name('academic.document');
            Route::post('academic-records/{id}/submit', [AcademicRecordController::class, 'submit'])->whereNumber('id')->name('academic.submit');

            Route::post('experiences', [ExperienceController::class, 'store'])->name('experience.store');
            Route::patch('experiences/{id}', [ExperienceController::class, 'update'])->whereNumber('id')->name('experience.update');
            Route::delete('experiences/{id}', [ExperienceController::class, 'destroy'])->whereNumber('id')->name('experience.destroy');
            Route::post('experiences/{id}/certificate', [ExperienceController::class, 'attachCertificate'])->whereNumber('id')->name('experience.certificate');
            Route::post('experiences/{id}/submit', [ExperienceController::class, 'submit'])->whereNumber('id')->name('experience.submit');

            Route::post('documents', [DocumentController::class, 'store'])->name('documents.store');

            Route::post('notifications/{id}/read', [NotificationController::class, 'markRead'])->name('notifications.read');

        });


        /*
        |--------------------------------------------------------------------------
        | Placement Drives
        |--------------------------------------------------------------------------
        */

        Route::get('/drives', function (Request $request) {

            $student = $request->user()->student;
            $student->load(['division', 'branch']);

            $drives = \App\Models\PlacementDrive::query()
                ->with(['company:id,name', 'eligibility', 'branches', 'departments.program'])
                ->where('status', \App\Enums\DriveStatus::PUBLISHED)
                ->where('graduation_year', $student->graduation_year)
                ->where(function ($target) use ($student) {
                    $target->whereHas('departments', fn ($department) => $department->where('departments.id', $student->department_id))
                        ->orWhere(function ($legacy) use ($student) {
                            $legacy->whereDoesntHave('departments')
                                ->whereHas('branches', function ($branch) use ($student) {
                                    $branch->where('branches.department_id', $student->department_id);
                                });
                        });
                })
                ->orderByDesc('created_at')
                ->get();

            return view('student.drives', [
                'active' => 'student.drives',
                'user' => $request->user(),
                'student' => $student,
                'drives' => $drives,
            ]);

        })->name('drives');


        Route::get('/drives/{drive}', function (Request $request, \App\Models\PlacementDrive $drive) {

            $student = $request->user()->student;
            $student->load(['department.program', 'division', 'branch']);

            // Mirror the API detail endpoint: students may inspect published/closed drives
            // targeted to their department, or drives they already applied to for history.
            $drive = \App\Models\PlacementDrive::query()
                ->whereIn('status', [\App\Enums\DriveStatus::PUBLISHED->value, \App\Enums\DriveStatus::CLOSED->value])
                ->where(function ($visible) use ($student) {
                    $visible->where(function ($target) use ($student) {
                        $target->where('graduation_year', $student->graduation_year)
                            ->where(function ($scope) use ($student) {
                                $scope->whereHas('departments', fn ($department) => $department->where('departments.id', $student->department_id))
                                    ->orWhere(function ($legacy) use ($student) {
                                        $legacy->whereDoesntHave('departments')
                                            ->whereHas('branches', function ($branch) use ($student) {
                                                $branch->where('branches.department_id', $student->department_id);
                                            });
                                    });
                            });
                    })->orWhereHas('applications', fn ($application) => $application->where('student_id', $student->id));
                })
                ->with(['branches.department', 'company', 'eligibility', 'departments.program', 'departments.divisions'])
                ->findOrFail($drive->id);

            $engine = app(\App\Services\EligibilityEngine::class);
            $eligibility = $engine->evaluate($student, $drive);

            return view('student.drive-show', [
                'active' => 'student.drives',
                'user' => $request->user(),
                'student' => $student,
                'drive' => $drive,
                'isEligible' => $eligibility->isEligible(),
                'hasApplied' => $student->applications()
                    ->where('drive_id', $drive->id)
                    ->exists(),
            ]);

        })->name('drives.show');


        Route::get('/drives/{drive}/apply', function (Request $request, \App\Models\PlacementDrive $drive) {

            $student = $request->user()->student;
            $student->load(['department.program', 'division', 'branch']);

            // Mirror /student/drives/{drive}: only published/closed drives targeted to this student's
            // department and batch (or drives the student already applied to) may be viewed.
            $drive = \App\Models\PlacementDrive::query()
                ->whereIn('status', [\App\Enums\DriveStatus::PUBLISHED->value, \App\Enums\DriveStatus::CLOSED->value])
                ->where(function ($visible) use ($student) {
                    $visible->where(function ($target) use ($student) {
                        $target->where('graduation_year', $student->graduation_year)
                            ->where(function ($scope) use ($student) {
                                $scope->whereHas('departments', fn ($department) => $department->where('departments.id', $student->department_id))
                                    ->orWhere(function ($legacy) use ($student) {
                                        $legacy->whereDoesntHave('departments')
                                            ->whereHas('branches', function ($branch) use ($student) {
                                                $branch->where('branches.department_id', $student->department_id);
                                            });
                                    });
                            });
                    })->orWhereHas('applications', fn ($application) => $application->where('student_id', $student->id));
                })
                ->with(['company', 'eligibility', 'branches', 'departments.program'])
                ->findOrFail($drive->id);

            $engine = app(\App\Services\EligibilityEngine::class);
            $eligibility = $engine->evaluate($student, $drive);

            $application = $student->applications()
                ->where('drive_id', $drive->id)
                ->first();
            $hasApplied = $application !== null;

            // Get primary resume
            $resume = $student->documents()
                ->where('document_type', 'RESUME')
                ->where('is_primary', true)
                ->where('status', '<>', \App\Enums\DocumentStatus::SUPERSEDED->value)
                ->first();

            return view('student.drive-apply', [
                'active' => 'student.drives',
                'user' => $request->user(),
                'student' => $student,
                'drive' => $drive,
                'eligibility' => $eligibility,
                'hasApplied' => $hasApplied,
                'application' => $application,
                'resume' => $resume,
            ]);

        })->name('drives.apply');


        /*
        |--------------------------------------------------------------------------
        | Applications
        |--------------------------------------------------------------------------
        */

        Route::get('/applications', function (Request $request) {

            $student = $request->user()->student;

            return view('student.applications', [
                'active' => 'student.applications',
                'user' => $request->user(),
                'student' => $student,
                'applications' => $student->applications()->with(['drive.company', 'history'])->latest()->get(),
            ]);

        })->name('applications');

    });


/*
|--------------------------------------------------------------------------
| T&P Coordinator Routes
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:tp_coordinator'])
    ->prefix('coordinator')
    ->name('coordinator.')
    ->group(function () {

        Route::get('/dashboard', [CoordinatorPageController::class, 'dashboard'])->name('dashboard');
        Route::get('/profile', [CoordinatorPageController::class, 'profile'])->name('profile');
        Route::get('/verification-queue', [CoordinatorPageController::class, 'queue'])->name('queue');

        Route::get('/students', [CoordinatorPageController::class, 'students'])->name('students');
        Route::get('/students/{id}', [CoordinatorPageController::class, 'student'])->whereNumber('id')->name('students.show');

        Route::get('/reupload-requests', [CoordinatorPageController::class, 'reuploads'])->name('reuploads');

        Route::get('/drives', [CoordinatorPageController::class, 'drives'])->name('drives');
        Route::get('/drives/{id}', [CoordinatorPageController::class, 'drive'])->whereNumber('id')->name('drives.show');

        Route::get('/applications', [CoordinatorPageController::class, 'applications'])->name('applications');
        Route::get('/applications/{id}', [CoordinatorPageController::class, 'application'])->whereNumber('id')->name('applications.show');

        Route::get('/placements', [CoordinatorPageController::class, 'placements'])->name('placements');
        Route::get('/reports', [CoordinatorPageController::class, 'reports'])->name('reports');
        Route::get('/reports/students.csv', [\App\Http\Controllers\Coordinator\ReportController::class, 'students'])->name('reports.students-csv');
        Route::get('/reports/placements.csv', [\App\Http\Controllers\Coordinator\ReportController::class, 'placements'])->name('reports.placements-csv');

        Route::get('/documents/{document}/download', DocumentDownloadController::class)->name('documents.download');

        /*
        | Write routes under the "/x/" convention: same controllers as the /api/*
        | JSON API, remounted on the web session + CSRF for the portal's forms.
        */
        Route::prefix('x')->name('x.')->group(function () {
            Route::post('/academic-records/{id}/approve', [\App\Http\Controllers\Coordinator\VerificationController::class, 'approveAcademicRecord'])->whereNumber('id')->name('academic.approve');
            Route::post('/academic-records/{id}/reject', [\App\Http\Controllers\Coordinator\VerificationController::class, 'rejectAcademicRecord'])->whereNumber('id')->name('academic.reject');
            Route::post('/academic-records/{id}/unlock', [\App\Http\Controllers\Coordinator\VerificationController::class, 'unlockAcademicRecord'])->whereNumber('id')->name('academic.unlock');

            Route::post('/experiences/{id}/approve', [\App\Http\Controllers\Coordinator\VerificationController::class, 'approveExperience'])->whereNumber('id')->name('experience.approve');
            Route::post('/experiences/{id}/reject', [\App\Http\Controllers\Coordinator\VerificationController::class, 'rejectExperience'])->whereNumber('id')->name('experience.reject');

            Route::post('/documents/{document}/approve', [\App\Http\Controllers\Coordinator\VerificationController::class, 'approveDocument'])->whereUuid('document')->name('document.approve');
            Route::post('/documents/{document}/reject', [\App\Http\Controllers\Coordinator\VerificationController::class, 'rejectDocument'])->whereUuid('document')->name('document.reject');

            Route::post('/students/{studentId}/reupload-requests', [\App\Http\Controllers\Coordinator\ReuploadRequestController::class, 'store'])->whereNumber('studentId')->name('reupload.store');
            Route::post('/reupload-requests/{id}/cancel', [\App\Http\Controllers\Coordinator\ReuploadRequestController::class, 'cancel'])->whereNumber('id')->name('reupload.cancel');
        });

    });


/*
|--------------------------------------------------------------------------
| TPO Routes
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:tpo'])
    ->prefix('tpo')
    ->name('tpo.')
    ->group(function () {

        Route::get('/dashboard', [TpoPageController::class, 'dashboard'])->name('dashboard');

        Route::get('/companies', [TpoPageController::class, 'companies'])->name('companies');

        Route::get('/drives', [TpoPageController::class, 'drives'])->name('drives');
        Route::get('/drives/create', [TpoPageController::class, 'createDrive'])->name('drives.create');
        Route::get('/drives/{id}', [TpoPageController::class, 'showDrive'])->whereNumber('id')->name('drives.show');
        Route::get('/drives/{id}/edit', [TpoPageController::class, 'editDrive'])->whereNumber('id')->name('drives.edit');

        Route::get('/applications', [TpoPageController::class, 'applications'])->name('applications');
        Route::get('/applications/{id}', [TpoPageController::class, 'showApplication'])->whereNumber('id')->name('applications.show');

        Route::get('/placements', [TpoPageController::class, 'placements'])->name('placements');
        Route::get('/reports', [TpoPageController::class, 'reports'])->name('reports');

    });


/*
|--------------------------------------------------------------------------
| System Admin Routes
|--------------------------------------------------------------------------
*/

Route::middleware(['auth', 'role:system_admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {

        Route::get('/dashboard', [AdminPageController::class, 'dashboard'])->name('dashboard');

    });


// Separate recruiter workspace, protected by recruiter-specific access middleware.
require __DIR__.'/recruiter-web.php';
