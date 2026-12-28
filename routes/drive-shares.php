<?php

use App\Http\Controllers\Web\CompanyAccessController;
use App\Http\Controllers\Web\DriveShareController;
use App\Http\Middleware\PrivateDriveShare;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth','role:tpo'])->prefix('tpo/drives/{drive}/shares')
    ->whereNumber('drive')->name('tpo.shares.')->controller(DriveShareController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'send')->middleware('throttle:20,1,drive-send')->name('send');
        Route::post('/{share}/revoke', 'revoke')->whereNumber('share')->name('revoke');
        Route::post('/review/{application}/{uuid}', 'review')->whereNumber('application')->whereUuid('uuid')->name('review');
    });

Route::prefix('company')->middleware([PrivateDriveShare::class])->name('share.')
    ->controller(CompanyAccessController::class)->group(function () {
        Route::get('invite/{token}', 'open')->where('token','[a-f0-9]{64}')->middleware('throttle:60,1,drive-open')->name('open');
        Route::prefix('review/{ref}')->whereUuid('ref')->group(function () {
            Route::get('/', 'gate')->name('gate');
            Route::post('code','sendCode')->middleware('throttle:6,10,drive-code')->name('code');
            Route::post('verify','verify')->middleware('throttle:20,10,drive-verify')->name('verify');
            Route::get('applicants','applicants')->name('applicants');
            Route::get('applicants.csv','export')->name('csv');
            Route::post('resumes.zip', 'archive')->middleware('throttle:12,1,share-zip')->name('archive');
            Route::get('resume/{application}','resume')->whereNumber('application')->name('resume');
            Route::post('leave','leave')->name('leave');
        });
    });
