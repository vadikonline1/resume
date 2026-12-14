<?php

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class StoreJobPostRequest extends JobPostRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...$this->commonRules(required: true),
            'external_id' => ['nullable', 'string', 'max:100', Rule::unique('job_posts', 'external_id')->where('company_id', $this->companyId())],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return $this->salaryChecks();
    }
}
