<?php

namespace App\Http\Requests\Api;

use App\Enums\EmploymentType;
use App\Enums\JobRemote;
use App\Enums\JobStatus;
use App\Models\ApiToken;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Regulile comune pentru anunțurile trimise prin API (docs/PLAN.md §4, Faza 10).
 *
 * Titlul și descrierea acceptă un șir (înțeles ca română) sau un obiect {ro, ru, en}.
 * Statusul acceptat de API: draft, published, closed. „rejected” e doar pentru moderatori.
 */
abstract class JobPostRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (['title', 'description'] as $field) {
            if ($this->has($field)) {
                $value = $this->input($field);

                $normalized[$field] = is_string($value) ? ['ro' => $value] : $value;
            }
        }

        $this->merge($normalized);
    }

    /**
     * @return array<string, mixed>
     */
    protected function commonRules(bool $required): array
    {
        $presence = $required ? 'required' : 'sometimes';

        return [
            'title' => [$presence, 'array'],
            'title.ro' => [Rule::requiredIf($required || $this->has('title')), 'string', 'max:150'],
            'title.ru' => ['nullable', 'string', 'max:150'],
            'title.en' => ['nullable', 'string', 'max:150'],
            'description' => [$presence, 'array'],
            'description.ro' => [Rule::requiredIf($required || $this->has('description')), 'string', 'max:10000'],
            'description.ru' => ['nullable', 'string', 'max:10000'],
            'description.en' => ['nullable', 'string', 'max:10000'],
            'status' => ['sometimes', Rule::in([JobStatus::Draft->value, JobStatus::Published->value, JobStatus::Closed->value])],
            'location' => ['nullable', 'string', 'max:150'],
            'remote' => ['sometimes', Rule::enum(JobRemote::class)],
            'employment_type' => ['nullable', Rule::enum(EmploymentType::class)],
            'salary_min' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'salary_max' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'currency' => ['nullable', Rule::in(config('jobs.currencies'))],
            'apply_url' => ['nullable', 'url:http,https', 'max:255'],
            'apply_email' => ['nullable', 'email', 'max:255'],
        ];
    }

    /**
     * Salariul cere moneda, iar minimul nu poate depăși maximul (ca în formularul din panou).
     *
     * @return list<callable(Validator): void>
     */
    protected function salaryChecks(): array
    {
        return [function (Validator $validator): void {
            $min = $this->input('salary_min');
            $max = $this->input('salary_max');

            if (($min !== null || $max !== null) && blank($this->input('currency'))) {
                $validator->errors()->add('currency', __('Choose the currency for the salary.'));
            }

            if ($min !== null && $max !== null && (int) $min > (int) $max) {
                $validator->errors()->add('salary_max', __('The maximum salary must be greater than or equal to the minimum.'));
            }
        }];
    }

    /**
     * Compania tokenului (setată de middleware-ul api.company).
     */
    protected function companyId(): ?int
    {
        $token = $this->user()?->currentAccessToken();

        return $token instanceof ApiToken ? $token->company_id : null;
    }
}
