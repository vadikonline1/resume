<?php

namespace App\Livewire\Forms;

use App\Enums\EmploymentType;
use App\Enums\JobRemote;
use App\Enums\PostCategory;
use App\Models\JobPost;
use App\Support\RichText;
use Illuminate\Validation\Rule;
use Livewire\Form;

class JobPostForm extends Form
{
    /** @var array<string, ?string> */
    public array $title = ['ro' => null, 'ru' => null, 'en' => null];

    /** @var array<string, ?string> */
    public array $description = ['ro' => null, 'ru' => null, 'en' => null];

    public ?string $location = null;

    public string $remote = JobRemote::Onsite->value;

    public ?string $employment_type = null;

    public ?string $category = null;

    public ?string $salary_min = null;

    public ?string $salary_max = null;

    public ?string $currency = null;

    public ?string $apply_url = null;

    public ?string $apply_email = null;

    public function fillFrom(JobPost $job): void
    {
        foreach (['ro', 'ru', 'en'] as $locale) {
            $this->title[$locale] = $job->getTranslation('title', $locale, false) ?: null;
            $this->description[$locale] = $job->getTranslation('description', $locale, false) ?: null;
        }

        $this->location = $job->location;
        $this->remote = $job->remote->value;
        $this->employment_type = $job->employment_type?->value;
        $this->category = $job->category?->value;
        $this->salary_min = $job->salary_min !== null ? (string) $job->salary_min : null;
        $this->salary_max = $job->salary_max !== null ? (string) $job->salary_max : null;
        $this->currency = $job->currency;
        $this->apply_url = $job->apply_url;
        $this->apply_email = $job->apply_email;
    }

    /**
     * Câmpurile goale devin null înainte de validare (Livewire trimite șiruri goale).
     */
    public function prepare(): void
    {
        $this->title = $this->blanksToNull($this->title);
        // Descrierea vine din editorul WYSIWYG: rămâne doar HTML-ul permis (App\Support\RichText).
        $this->description = array_map(
            fn (?string $value) => $value === null ? null : (RichText::clean($value) ?: null),
            $this->blanksToNull($this->description),
        );

        foreach (['location', 'employment_type', 'category', 'salary_min', 'salary_max', 'currency', 'apply_url', 'apply_email'] as $field) {
            $this->{$field} = $this->blankToNull($this->{$field});
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title.ro' => ['required', 'string', 'max:150'],
            'title.ru' => ['nullable', 'string', 'max:150'],
            'title.en' => ['nullable', 'string', 'max:150'],
            'description.ro' => ['required', 'string', 'max:20000'],
            'description.ru' => ['nullable', 'string', 'max:20000'],
            'description.en' => ['nullable', 'string', 'max:20000'],
            'location' => ['nullable', 'string', 'max:150'],
            'remote' => ['required', Rule::enum(JobRemote::class)],
            'employment_type' => ['nullable', Rule::enum(EmploymentType::class)],
            'category' => ['nullable', Rule::enum(PostCategory::class)],
            'salary_min' => ['nullable', 'integer', 'min:0', 'max:100000000', $this->salaryNeedsCurrency(...)],
            'salary_max' => ['nullable', 'integer', 'min:0', 'max:100000000', $this->salaryNeedsCurrency(...), $this->salaryRangeIsValid(...)],
            'currency' => ['nullable', Rule::in(config('jobs.currencies'))],
            'apply_url' => ['nullable', 'url:http,https', 'max:255'],
            'apply_email' => ['nullable', 'email', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.ro.required' => __('Enter the job title in Romanian (the main language).'),
            'description.ro.required' => __('Enter the description in Romanian (the main language).'),
        ];
    }

    /**
     * Salariul cere moneda (regula se aplică doar când există o valoare de salariu).
     */
    private function salaryNeedsCurrency(string $attribute, mixed $value, \Closure $fail): void
    {
        if ($this->currency === null) {
            $fail(__('Choose the currency for the salary.'));
        }
    }

    /**
     * Minimul nu poate depăși maximul.
     */
    private function salaryRangeIsValid(string $attribute, mixed $value, \Closure $fail): void
    {
        if ($this->salary_min !== null && $this->salary_max !== null && (int) $this->salary_min > (int) $this->salary_max) {
            $fail(__('The maximum salary must be greater than or equal to the minimum.'));
        }
    }

    /**
     * Atributele scalare pentru JobPost (fără traduceri și status).
     *
     * @return array<string, mixed>
     */
    public function attributes(): array
    {
        return [
            'location' => $this->location,
            'remote' => $this->remote,
            'employment_type' => $this->employment_type,
            'category' => $this->category,
            'salary_min' => $this->salary_min !== null ? (int) $this->salary_min : null,
            'salary_max' => $this->salary_max !== null ? (int) $this->salary_max : null,
            'currency' => $this->currency,
            'apply_url' => $this->apply_url,
            'apply_email' => $this->apply_email,
        ];
    }

    /**
     * Traducerile completate (limbile goale nu se salvează).
     *
     * @return array<string, string>
     */
    public function translations(string $field): array
    {
        return array_filter($this->{$field}, fn (?string $text) => $text !== null && $text !== '');
    }

    /**
     * @param  array<string, ?string>  $values
     * @return array<string, ?string>
     */
    private function blanksToNull(array $values): array
    {
        return array_map(fn (?string $value) => $this->blankToNull($value), $values);
    }

    private function blankToNull(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
