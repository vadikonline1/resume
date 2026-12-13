<?php

namespace App\Livewire\Forms;

use App\Enums\CompanySize;
use App\Models\Company;
use Illuminate\Validation\Rule;
use Livewire\Form;

class CompanyForm extends Form
{
    public string $name = '';

    public string $legal_name = '';

    public string $tax_id = '';

    public string $website = '';

    public string $email = '';

    public string $phone = '';

    public string $country = '';

    public string $city = '';

    public string $industry = '';

    public string $size = '';

    public string $description = '';

    public function fillFrom(Company $company): void
    {
        $this->name = $company->name;
        $this->legal_name = (string) $company->legal_name;
        $this->tax_id = (string) $company->tax_id;
        $this->website = (string) $company->website;
        $this->email = (string) $company->email;
        $this->phone = (string) $company->phone;
        $this->country = (string) $company->country;
        $this->city = (string) $company->city;
        $this->industry = (string) $company->industry;
        $this->size = (string) $company->size?->value;
        $this->description = (string) $company->description;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'tax_id' => ['nullable', 'string', 'max:50'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'country' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'industry' => ['nullable', 'string', 'max:100'],
            'size' => ['nullable', Rule::enum(CompanySize::class)],
            'description' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function validationAttributes(): array
    {
        return [
            'name' => __('company name'),
            'legal_name' => __('legal name'),
            'tax_id' => __('tax ID'),
            'website' => __('website'),
            'email' => __('email'),
            'phone' => __('phone'),
            'country' => __('country'),
            'city' => __('city'),
            'industry' => __('industry'),
            'size' => __('company size'),
            'description' => __('description'),
        ];
    }

    /**
     * Datele validate, cu șirurile goale transformate în null.
     *
     * @return array<string, string|null>
     */
    public function payload(): array
    {
        /** @var array<string, string> $data */
        $data = $this->validate();

        return array_map(fn (string $value) => $value === '' ? null : $value, $data);
    }
}
