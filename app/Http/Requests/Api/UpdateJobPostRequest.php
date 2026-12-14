<?php

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Actualizare parțială: câmpurile lipsă rămân neschimbate.
 */
class UpdateJobPostRequest extends JobPostRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return $this->commonRules(required: false);
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return $this->salaryChecks();
    }
}
