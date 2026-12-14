<?php

namespace App\Http\Requests\Api;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * PUT /jobs/by-external/{externalId}: creează sau actualizează anunțul cu acest ID extern.
 * ID-ul vine din URL; un external_id trimis în corp este ignorat.
 */
class UpsertJobPostRequest extends JobPostRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return $this->commonRules(required: true);
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return $this->salaryChecks();
    }
}
