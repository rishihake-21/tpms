<?php

use App\Models\User;
use App\Services\StudentReminders;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Validation\Rules\Password;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('tpms:reminders', function (StudentReminders $reminders) {
    $reminders->send();
})->purpose('Remind students about closing drives and upcoming interviews');

Schedule::command('tpms:reminders')->everyFiveMinutes()->withoutOverlapping(30);

Schedule::command('sanctum:prune-expired --hours=24')->daily();

Artisan::command('tpms:staff {role} {email} {name} {--department=}', function () {
    $data = validator([
        'role' => $this->argument('role'), 'email' => strtolower($this->argument('email')),
        'name' => $this->argument('name'), 'department_id' => $this->option('department'),
    ], [
        'role' => 'required|in:trainer,hod', 'name' => 'required|string|max:150',
        'email' => 'required|email|max:190|unique:users,email',
        'department_id' => 'required_if:role,hod|prohibited_if:role,trainer|nullable|integer|exists:departments,id',
    ])->validate();
    $password = $this->secret('Initial password');
    validator(['password' => $password], ['password' => ['required', Password::min(12)->mixedCase()->numbers()]])->validate();
    User::create($data + ['password' => $password]);
    $this->info('Staff account created.');
})->purpose('Create a trainer or department head with a private password prompt');
