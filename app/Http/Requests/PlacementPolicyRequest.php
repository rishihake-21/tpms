<?php

namespace App\Http\Requests;

use App\Models\Company;
use App\Models\PlacementPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class PlacementPolicyRequest extends FormRequest
{
    public function rules(): array
    {
        $noExceptions = $this->input('mode') !== PlacementPolicy::SECOND_OFFER;

        $rules = [
            'mode' => ['required', Rule::in(array_keys(PlacementPolicy::MODES))],
            'min_increase_percent' => [Rule::prohibitedIf($noExceptions), 'nullable', 'integer', 'between:1,1000'],
            'dream_company_ids' => [Rule::prohibitedIf($noExceptions), 'array', 'list'],
            'dream_company_ids.*' => ['integer', 'min:1', 'distinct'],
        ];
        if ($this->isMethod('PUT')) {
            return $rules + ['version' => ['required', 'integer', 'min:1']];
        }

        return $rules + [
            'company_id' => ['bail', 'required', 'integer', Rule::exists('companies', 'id')->where('is_active', true)],
            'current_ctc' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,1000'],
            'proposed_ctc' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,1000'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $ids = $this->input('dream_company_ids', []);
            if ($ids && Company::query()->whereIn('id', $ids)->where('is_active', true)->count() !== count($ids)) {
                $validator->errors()->add('dream_company_ids', 'Select only active companies from the list.');
            }

            if ($this->input('mode') === PlacementPolicy::SECOND_OFFER
                && ! $this->filled('min_increase_percent') && empty($this->input('dream_company_ids'))) {
                $validator->errors()->add('exceptions', 'Set a minimum increase, select a dream company, or choose both.');
            }
        }];
    }

    public function settings(): array
    {
        $ids = array_map('intval', $this->validated('dream_company_ids', []));
        sort($ids);

        return [
            'mode' => $this->validated('mode'),
            'min_increase_percent' => $this->filled('min_increase_percent') ? $this->integer('min_increase_percent') : null,
            'dream_company_ids' => $ids,
        ];
    }
}
