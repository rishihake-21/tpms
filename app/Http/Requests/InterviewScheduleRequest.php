<?php

namespace App\Http\Requests;

use App\Models\Interview;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class InterviewScheduleRequest extends FormRequest
{
    public const MAX_CANDIDATES = 50;

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('venue'))) {
            $this->merge(['venue' => Str::squish($this->input('venue'))]);
        }
    }

    public function rules(): array
    {
        $common = [
            'starts_at' => ['required', 'date_format:Y-m-d\\TH:i'],
            'duration_minutes' => ['required', 'integer', 'between:5,240'],
            'venue' => ['required', 'string', 'max:150', 'not_regex:/[[:cntrl:]]/'],
        ];

        if ($this->isMethod('PATCH')) {
            return $common + [
                'version' => ['required', 'integer', 'min:1'],
                'round' => ['prohibited'],
                'application_ids' => ['prohibited'],
            ];
        }

        return $common + [
            'round' => ['required', Rule::in(array_keys(Interview::ROUNDS))],
            'application_ids' => ['required', 'array', 'list', 'min:1', 'max:'.self::MAX_CANDIDATES],
            'application_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
        ];
    }
}
