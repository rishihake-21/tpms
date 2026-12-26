<?php

use App\Http\Controllers\Web\RecruiterPageController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'role:recruiter', 'recruiter.active'])
    ->prefix('recruiter')
    ->name('recruiter.')
    ->group(function () {
        Route::get('/dashboard', RecruiterPageController::class)->name('dashboard');
    });
