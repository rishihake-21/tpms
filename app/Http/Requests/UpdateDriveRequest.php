<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

class UpdateDriveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->application_deadline) && trim($this->application_deadline) !== '' && strtotime($this->application_deadline) !== false) {
            try {
                $this->merge([
                    'application_deadline' => Carbon::parse($this->application_deadline, config('tpms.timezone', 'Asia/Kolkata'))->utc()->toIso8601String(),
                ]);
            } catch (\Throwable) {
                // Leave original value so the `date` validation rule reports a clean 422.
            }
        }
    }

    public function rules(): array
    {
        return DriveRules::rules(partial: true);
    }
}
