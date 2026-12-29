<?php

use App\Http\Controllers\Web\CareerController;
use App\Http\Controllers\Web\HiringController;
use App\Http\Controllers\Web\TrainingController;
use App\Services\DepartmentStatsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:recruiter', 'recruiter.active'])->group(function () {
    Route::get('recruiter/hiring', [HiringController::class, 'index'])->name('recruiter.hiring');
    Route::post('recruiter/proposals', [HiringController::class, 'submit'])->name('recruiter.submit');
    Route::post('recruiter/recommend/{id}', [HiringController::class, 'recommend'])->whereNumber('id')->name('recruiter.recommend');
});
Route::middleware(['auth', 'role:tpo'])->group(function () {
    Route::get('tpo/hiring', [HiringController::class, 'index'])->name('tpo.hiring');
    Route::post('tpo/proposals/{proposal}', [HiringController::class, 'review'])->name('tpo.review');
    Route::post('tpo/recommend/{id}', [HiringController::class, 'decide'])->whereNumber('id')->name('tpo.decide');
    Route::post('tpo/rounds/{drive}', [HiringController::class, 'round'])->name('tpo.round');
    Route::post('tpo/results/{round}/{id}', [HiringController::class, 'score'])->whereNumber(['round', 'id'])->name('tpo.score');
    Route::post('training', [TrainingController::class, 'create'])->name('training.create');
});
Route::middleware(['auth', 'role:tpo,trainer,student'])->group(function () {
    Route::get('training', [TrainingController::class, 'index'])->name('training');
    Route::get('training/{id}', [TrainingController::class, 'show'])->whereNumber('id')->name('training.show');
});
Route::middleware(['auth', 'role:tpo,trainer'])->group(function () {
    Route::post('training/{id}/sessions', [TrainingController::class, 'schedule'])->whereNumber('id')->name('training.schedule');
    Route::post('training/{id}/sessions/{session}/results', [TrainingController::class, 'record'])->whereNumber(['id', 'session'])->name('training.record');
});

Route::get('hod/dashboard', function (Request $request, DepartmentStatsService $stats) {
    $request->validate(['year' => 'nullable|integer|between:2000,2100']);
    $department = $request->user()->department()->firstOrFail();
    $summary = $stats->dashboard($department->id, $request->integer('year') ?: null);

    return view('work.hod', compact('department', 'summary'));
})->middleware(['auth', 'role:hod'])->name('hod.dashboard');

Route::get('career', [CareerController::class, 'index'])->middleware(['auth', 'role:tpo,student'])->name('career');
Route::middleware(['auth', 'role:student'])->group(function () {
    Route::post('career/offers/{id}', [CareerController::class, 'decide'])->whereNumber('id')->name('career.decide');
    Route::post('career/outcome', [CareerController::class, 'outcome'])->name('career.outcome');
    Route::post('career/internships/{id}', [CareerController::class, 'progress'])->whereNumber('id')->name('career.progress');
});
Route::middleware(['auth', 'role:tpo'])->group(function () {
    Route::post('career/reviews/{id}', [CareerController::class, 'feedback'])->whereNumber('id')->name('career.feedback');
    Route::get('career/outcomes.csv', [CareerController::class, 'export'])->name('career.export');
    Route::get('tpo/contacts', [CareerController::class, 'companies'])->name('tpo.contacts');
    Route::post('tpo/contacts', [CareerController::class, 'contact'])->name('tpo.contact');
    Route::post('tpo/contacts/{id}', [CareerController::class, 'complete'])->whereNumber('id')->name('tpo.complete');
});
