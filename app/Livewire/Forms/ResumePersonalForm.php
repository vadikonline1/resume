<?php

namespace App\Livewire\Forms;

use App\Models\ResumePersonal;
use Livewire\Form;

class ResumePersonalForm extends Form
{
    public const MAX_LINKS = 6;

    public string $first_name = '';

    public string $last_name = '';

    public string $headline = '';

    public string $email = '';

    public string $phone = '';

    public string $address = '';

    public string $birth_date = '';

    public string $city = '';

    public string $country = '';

    public string $nationality = '';

    /** @var list<array{label: string, url: string}> */
    public array $links = [];

    public function fillFrom(ResumePersonal $personal, string $locale): void
    {
        $this->first_name = (string) $personal->first_name;
        $this->last_name = (string) $personal->last_name;
        $this->headline = (string) $personal->getTranslation('headline', $locale, false);
        $this->email = (string) $personal->email;
        $this->phone = (string) $personal->phone;
        $this->address = (string) $personal->address;
        $this->birth_date = (string) $personal->birth_date;
        $this->city = (string) $personal->city;
        $this->country = (string) $personal->country;
        $this->nationality = (string) $personal->nationality;
        $this->links = array_map(
            fn (array $link) => ['label' => $link['label'], 'url' => $link['url']],
            $personal->links ?? [],
        );
    }

    public function addLink(): void
    {
        if (count($this->links) < self::MAX_LINKS) {
            $this->links[] = ['label' => '', 'url' => ''];
        }
    }

    public function removeLink(int $index): void
    {
        $this->links = array_values(array_filter(
            $this->links,
            fn (int $key) => $key !== $index,
            ARRAY_FILTER_USE_KEY,
        ));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'headline' => ['nullable', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50', 'regex:/^[0-9+()\-.\s]{5,50}$/'],
            'address' => ['nullable', 'string', 'max:255'],
            'birth_date' => ['nullable', 'date_format:Y-m-d', 'before:today', 'after:1900-01-01'],
            'city' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', 'max:100'],
            'nationality' => ['nullable', 'string', 'max:100'],
            'links' => ['array', 'max:'.self::MAX_LINKS],
            'links.*.label' => ['nullable', 'string', 'max:50'],
            'links.*.url' => ['required', 'url:http,https', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function validationAttributes(): array
    {
        return [
            'first_name' => __('first name'),
            'last_name' => __('last name'),
            'headline' => __('headline'),
            'email' => __('email'),
            'phone' => __('phone'),
            'address' => __('address'),
            'birth_date' => __('date of birth'),
            'city' => __('city'),
            'country' => __('country'),
            'nationality' => __('nationality'),
            'links.*.label' => __('link name'),
            'links.*.url' => __('link address'),
        ];
    }

    public function saveTo(ResumePersonal $personal, string $locale): void
    {
        $this->validate();

        $blankToNull = fn (string $value): ?string => trim($value) === '' ? null : trim($value);

        $personal->fill([
            'first_name' => $blankToNull($this->first_name),
            'last_name' => $blankToNull($this->last_name),
            'email' => $blankToNull($this->email),
            'phone' => $blankToNull($this->phone),
            'address' => $blankToNull($this->address),
            'birth_date' => $blankToNull($this->birth_date),
            'city' => $blankToNull($this->city),
            'country' => $blankToNull($this->country),
            'nationality' => $blankToNull($this->nationality),
            'links' => array_map(
                fn (array $link) => ['label' => trim($link['label']), 'url' => trim($link['url'])],
                $this->links,
            ),
        ]);
        $personal->setTranslation('headline', $locale, trim($this->headline));
        $personal->save();
    }
}
