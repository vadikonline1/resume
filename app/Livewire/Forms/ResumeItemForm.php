<?php

namespace App\Livewire\Forms;

use App\Enums\DrivingLicenceCategory;
use App\Enums\LanguageLevel;
use App\Enums\ResumeSectionType;
use App\Enums\SkillLevel;
use App\Models\ResumeItem;
use App\Models\ResumeSection;
use App\Support\RichText;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Form;

class ResumeItemForm extends Form
{
    public ?int $sectionId = null;

    public ?int $itemId = null;

    public string $type = '';

    public string $title = '';

    public string $subtitle = '';

    public string $location = '';

    public string $description = '';

    public string $url = '';

    public string $level = '';

    public bool $native = false;

    /** @var array<string, string> */
    public array $cefr = [];

    /** @var list<string> */
    public array $categories = [];

    public string $start_date = '';

    public string $end_date = '';

    public bool $is_current = false;

    public function start(ResumeSection $section, ?ResumeItem $item, string $locale): void
    {
        $this->reset();
        $this->resetValidation();
        $this->sectionId = $section->id;
        $this->type = $section->type->value;
        $this->cefr = array_fill_keys(array_keys(LanguageLevel::skills()), '');

        if (! $item) {
            return;
        }

        $this->itemId = $item->id;
        $this->title = (string) $item->getTranslation('title', $locale, false);
        $this->subtitle = (string) $item->getTranslation('subtitle', $locale, false);
        $this->location = (string) $item->getTranslation('location', $locale, false);
        $this->description = (string) $item->getTranslation('description', $locale, false);
        $this->url = (string) $item->metaValue('url');
        $this->level = (string) $item->metaValue('level');
        $this->native = (bool) $item->metaValue('native');
        $this->cefr = array_merge($this->cefr, array_map('strval', (array) ($item->metaValue('cefr') ?? [])));
        $this->categories = DrivingLicenceCategory::sort((array) ($item->metaValue('categories') ?? []))
            ?: DrivingLicenceCategory::parse((string) $item->getTranslation('title', $locale));
        $this->start_date = (string) $item->start_date?->format('Y-m');
        $this->end_date = (string) $item->end_date?->format('Y-m');
        $this->is_current = $item->is_current;
    }

    public function sectionType(): ResumeSectionType
    {
        return ResumeSectionType::from($this->type);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $type = ResumeSectionType::tryFrom($this->type);
        $has = fn (string $field): bool => $type?->hasField($field) ?? false;

        return [
            'title' => $has('title') ? ['required', 'string', 'max:150'] : ['nullable'],
            'subtitle' => ['nullable', 'string', 'max:150'],
            'location' => ['nullable', 'string', 'max:150'],
            // Descrierea vine din editorul WYSIWYG (HTML): limita se aplică textului, nu etichetelor.
            'description' => [
                $type === ResumeSectionType::Summary ? 'required' : 'nullable',
                'string',
                'max:20000',
                function (string $attribute, mixed $value, Closure $fail): void {
                    $text = RichText::plain((string) $value);
                    if (mb_strlen($text) > 3000) {
                        $fail(__('validation.max.string', ['attribute' => __('description'), 'max' => 3000]));
                    }
                    if ($text === '' && trim((string) $value) !== '' && ResumeSectionType::tryFrom($this->type) === ResumeSectionType::Summary) {
                        $fail(__('validation.required', ['attribute' => __('description')]));
                    }
                },
            ],
            'categories' => [$has('categories') ? 'required' : 'nullable', 'array'],
            'categories.*' => [Rule::in(DrivingLicenceCategory::values())],
            'url' => ['nullable', 'url:http,https', 'max:255'],
            'level' => ['nullable', Rule::enum(SkillLevel::class)],
            'native' => ['boolean'],
            'cefr' => ['array'],
            'cefr.*' => ['nullable', Rule::in(LanguageLevel::values())],
            'start_date' => ['nullable', 'date_format:Y-m'],
            'end_date' => ['nullable', 'date_format:Y-m', 'exclude_if:is_current,true', 'after_or_equal:start_date'],
            'is_current' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function validationAttributes(): array
    {
        return [
            'title' => __('title'),
            'subtitle' => __('subtitle'),
            'location' => __('location'),
            'description' => __('description'),
            'url' => __('link'),
            'level' => __('level'),
            'cefr.*' => __('level'),
            'categories' => __('categories'),
            'start_date' => __('start date'),
            'end_date' => __('end date'),
        ];
    }

    /**
     * Salvează elementul în limba de editare; celelalte limbi rămân neatinse.
     */
    public function saveTo(ResumeItem $item, string $locale): void
    {
        $this->validate();
        $type = $this->sectionType();

        foreach (['title', 'subtitle', 'location'] as $field) {
            $value = $type->hasField($field) ? trim($this->{$field}) : '';
            $item->setTranslation($field, $locale, $value);
        }
        $item->setTranslation('description', $locale, $type->hasField('description') ? RichText::clean($this->description) : '');

        $categories = $type->hasField('categories') ? DrivingLicenceCategory::sort($this->categories) : [];
        if ($categories !== []) {
            // Categoriile nu se traduc; titlul le ține și ca text, pentru căutare și compatibilitate.
            $item->setTranslations('title', array_fill_keys($item->section->resume->locales(), implode(', ', $categories)));
        }

        $meta = array_filter([
            'url' => $type->hasField('url') ? trim($this->url) : null,
            'level' => $type->hasField('level') ? $this->level : null,
            'native' => $type->hasField('cefr') && $this->native ? true : null,
            'cefr' => $type->hasField('cefr') && ! $this->native ? array_filter($this->cefr) : null,
            'categories' => $categories ?: null,
        ], fn ($value) => $value !== null && $value !== '' && $value !== []);

        $hasDates = $type->hasField('dates');
        $item->meta = $meta ?: null;
        $item->start_date = $hasDates && $this->start_date !== '' ? Carbon::createFromFormat('Y-m-d', $this->start_date.'-01')?->toImmutable() : null;
        $item->is_current = $hasDates && $this->is_current;
        $item->end_date = $hasDates && ! $this->is_current && $this->end_date !== '' ? Carbon::createFromFormat('Y-m-d', $this->end_date.'-01')?->toImmutable() : null;
        $item->save();
    }
}
