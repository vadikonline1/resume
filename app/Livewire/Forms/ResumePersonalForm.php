<?php

namespace App\Livewire\Forms;

use App\Enums\Relocation;
use App\Enums\SocialNetwork;
use App\Enums\WorkMode;
use App\Models\ResumePersonal;
use Illuminate\Validation\Rule;
use Livewire\Form;

class ResumePersonalForm extends Form
{
    public const MAX_LINKS = 10;

    public const MAX_NATIONALITIES = 4;

    public string $first_name = '';

    public string $last_name = '';

    public string $headline = '';

    public string $email = '';

    public string $phone = '';

    public string $address = '';

    public string $birth_date = '';

    public string $city = '';

    public string $country = '';

    /** @var list<string> */
    public array $nationalities = [''];

    /** @var list<string> */
    public array $work_modes = [];

    public string $relocation = '';

    /** @var list<array{network: string, label: string, url: string}> */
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
        $this->nationalities = $personal->nationalities() ?: [''];
        $this->work_modes = WorkMode::sort($personal->work_modes ?? []);
        $this->relocation = (string) $personal->relocation?->value;
        $this->links = array_map(
            fn (array $link) => [
                'network' => (SocialNetwork::tryFrom((string) ($link['network'] ?? '')) ?? SocialNetwork::guess($link['url']))->value,
                'label' => $link['label'],
                'url' => $link['url'],
            ],
            $personal->links ?? [],
        );
    }

    public function addLink(string $network = ''): void
    {
        if (count($this->links) < self::MAX_LINKS) {
            $this->links[] = ['network' => (SocialNetwork::tryFrom($network) ?? SocialNetwork::LinkedIn)->value, 'label' => '', 'url' => ''];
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

    public function addNationality(): void
    {
        if (count($this->nationalities) < self::MAX_NATIONALITIES) {
            $this->nationalities[] = '';
        }
    }

    public function removeNationality(int $index): void
    {
        $this->nationalities = array_values(array_filter(
            $this->nationalities,
            fn (int $key) => $key !== $index,
            ARRAY_FILTER_USE_KEY,
        )) ?: [''];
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
            'nationalities' => ['array', 'max:'.self::MAX_NATIONALITIES],
            'nationalities.*' => ['nullable', 'string', 'max:60', 'not_regex:/,/'],
            'work_modes' => ['array'],
            'work_modes.*' => [Rule::enum(WorkMode::class)],
            'relocation' => ['nullable', Rule::enum(Relocation::class)],
            'links' => ['array', 'max:'.self::MAX_LINKS],
            'links.*.network' => ['required', Rule::enum(SocialNetwork::class)],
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
            'nationalities.*' => __('nationality'),
            'work_modes.*' => __('work mode'),
            'relocation' => __('relocation'),
            'links.*.network' => __('network'),
            'links.*.label' => __('link name'),
            'links.*.url' => __('link address'),
        ];
    }

    public function saveTo(ResumePersonal $personal, string $locale): void
    {
        // Numele de utilizator (ex. „vadikonline1” la GitHub) devine link complet înainte de validare.
        $this->links = array_map(function (array $link): array {
            $network = SocialNetwork::tryFrom($link['network']) ?? SocialNetwork::Other;

            return ['network' => $network->value, 'label' => trim($link['label']), 'url' => $network->normalize($link['url'])];
        }, $this->links);

        $this->validate();

        $blankToNull = fn (string $value): ?string => trim($value) === '' ? null : trim($value);
        $nationalities = array_values(array_unique(array_filter(array_map('trim', $this->nationalities))));

        $personal->fill([
            'first_name' => $blankToNull($this->first_name),
            'last_name' => $blankToNull($this->last_name),
            'email' => $blankToNull($this->email),
            'phone' => $blankToNull($this->phone),
            'address' => $blankToNull($this->address),
            'birth_date' => $blankToNull($this->birth_date),
            'city' => $blankToNull($this->city),
            'country' => $blankToNull($this->country),
            'nationality' => $nationalities === [] ? null : implode(', ', $nationalities),
            'work_modes' => WorkMode::sort($this->work_modes) ?: null,
            'relocation' => $this->relocation === '' ? null : $this->relocation,
            // Eticheta rămâne cea scrisă de persoană; goală = numele rețelei (sau domeniul) la afișare.
            'links' => array_map(function (array $link): array {
                return ['network' => $link['network'], 'label' => $link['label'], 'url' => $link['url']];
            }, $this->links),
        ]);
        $personal->setTranslation('headline', $locale, trim($this->headline));
        $personal->save();
    }
}
