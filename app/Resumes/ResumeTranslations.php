<?php

namespace App\Resumes;

use App\Enums\ResumeSectionType;
use App\Models\Resume;
use App\Models\ResumeItem;
use App\Models\ResumePersonal;
use App\Models\ResumeSection;

/**
 * Câmpurile traductibile ale unui CV și gradul de completare per limbă (docs/PLAN.md §7).
 *
 * Un câmp „contează” într-o limbă dacă are text în limba principală; e tradus dacă are text și în limba țintă.
 * Câmpurile netraductibile (nume, email, date, linkuri, niveluri) nu intră în calcul.
 *
 * @phpstan-type Field array{key: string, group_key: string, group: string, label: string, model: ResumePersonal|ResumeSection|ResumeItem, field: string, multiline: bool, max: int}
 */
final class ResumeTranslations
{
    /** Lungimile maxime, aceleași ca în formularele editorului. */
    public const MAX = ['headline' => 150, 'section_title' => 100, 'title' => 150, 'subtitle' => 150, 'location' => 150, 'description' => 3000];

    /** Câmpurile traductibile ale unui element, în ordinea din formular. */
    private const ITEM_FIELDS = ['title', 'subtitle', 'location', 'description'];

    /**
     * Toate câmpurile traductibile ale CV-ului, în ordinea din editor.
     *
     * @return list<Field>
     */
    public static function fields(Resume $resume): array
    {
        $resume->loadMissing(['personal', 'sections.items']);
        $fields = [];

        if ($resume->personal) {
            $fields[] = [
                'key' => 'p_headline',
                'group_key' => 'personal',
                'group' => (string) __('Personal information'),
                'label' => (string) __('Headline'),
                'model' => $resume->personal,
                'field' => 'headline',
                'multiline' => false,
                'max' => self::MAX['headline'],
            ];
        }

        foreach ($resume->sections as $section) {
            $section->setRelation('resume', $resume);
            $group = $section->displayTitle($resume->default_locale);

            $fields[] = [
                'key' => 's'.$section->id.'_title',
                'group_key' => 's'.$section->id,
                'group' => $group,
                'label' => (string) __('Section title'),
                'model' => $section,
                'field' => 'title',
                'multiline' => false,
                'max' => self::MAX['section_title'],
            ];

            foreach ($section->items as $item) {
                $item->setRelation('section', $section);

                foreach (self::ITEM_FIELDS as $field) {
                    if (! $section->type->hasField($field)) {
                        continue;
                    }

                    $fields[] = [
                        'key' => 'i'.$item->id.'_'.$field,
                        'group_key' => 's'.$section->id,
                        'group' => $group,
                        'label' => $section->type->fieldLabel($field),
                        'model' => $item,
                        'field' => $field,
                        'multiline' => $field === 'description',
                        'max' => self::MAX[$field],
                    ];
                }
            }
        }

        return $fields;
    }

    /**
     * Textul unui câmp într-o limbă, fără fallback.
     *
     * @param  Field  $field
     */
    public static function value(array $field, string $locale): string
    {
        /** @var ResumePersonal|ResumeSection|ResumeItem $model */
        $model = $field['model'];

        return trim((string) $model->getTranslation($field['field'], $locale, false));
    }

    /**
     * Procentul de completare pentru fiecare limbă activată (limba principală e mereu 100%).
     *
     * @return array<string, int>
     */
    public static function completion(Resume $resume): array
    {
        $fields = self::fields($resume);
        $source = array_values(array_filter($fields, fn (array $field) => self::value($field, $resume->default_locale) !== ''));
        $result = [];

        foreach ($resume->locales() as $locale) {
            if ($locale === $resume->default_locale || $source === []) {
                $result[$locale] = 100;

                continue;
            }

            $done = count(array_filter($source, fn (array $field) => self::value($field, $locale) !== ''));
            // floor: „100%” apare doar când chiar totul e tradus.
            $result[$locale] = (int) floor($done * 100 / count($source));
        }

        return $result;
    }

    /**
     * Salvează traducerea unui câmp; textul gol șterge traducerea (limba principală nu se poate goli aici).
     *
     * @param  Field  $field
     */
    public static function save(Resume $resume, array $field, string $locale, string $value): void
    {
        /** @var ResumePersonal|ResumeSection|ResumeItem $model */
        $model = $field['model'];
        $value = trim($value);

        if ($value === '') {
            if ($locale === $resume->default_locale && self::isRequired($field)) {
                return;
            }
            $model->forgetTranslation($field['field'], $locale);
        } else {
            $model->setTranslation($field['field'], $locale, $value);
        }

        if ($model->isDirty()) {
            $model->save();
            $resume->touch();
        }
    }

    /**
     * Câmpurile obligatorii în limba principală (ca în editor): titlul elementelor, textul rezumatului,
     * titlul secțiunilor personalizate.
     *
     * @param  Field  $field
     */
    public static function isRequired(array $field): bool
    {
        $model = $field['model'];

        return match (true) {
            $model instanceof ResumeItem => $field['field'] === 'title' || ($field['field'] === 'description' && $model->section->type === ResumeSectionType::Summary),
            $model instanceof ResumeSection => $model->type === ResumeSectionType::Custom,
            default => false,
        };
    }

    /**
     * @param  list<Field>  $fields
     * @return Field|null
     */
    public static function find(array $fields, string $key): ?array
    {
        foreach ($fields as $field) {
            if ($field['key'] === $key) {
                return $field;
            }
        }

        return null;
    }
}
