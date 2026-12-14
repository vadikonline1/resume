<?php

namespace App\Actions\Resumes;

use App\Enums\DrivingLicenceCategory;
use App\Enums\LanguageLevel;
use App\Enums\ResumeImportStatus;
use App\Enums\ResumeSectionType;
use App\Imports\ImportDraft;
use App\Models\Resume;
use App\Models\ResumeImport;
use App\Models\ResumeItem;
use App\Models\ResumePersonal;
use App\Models\ResumeSection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Aplică draftul verificat: creează un CV nou sau completează unul existent, în limba detectată.
 * Draftul se normalizează din nou (vine din formular), apoi se șterge din import (GDPR).
 */
class ApplyResumeImport
{
    /**
     * @param  array<mixed>  $draft  draftul editat în ecranul de verificare
     * @param  list<int>  $sectionIndexes  secțiunile acceptate (indexuri în draft)
     */
    public function handle(ResumeImport $import, User $user, array $draft, array $sectionIndexes, bool $includePersonal, ?Resume $target = null, ?string $title = null): Resume
    {
        $draft = ImportDraft::normalize($draft);
        $locale = $draft['locale'];

        $sections = [];
        foreach ($draft['sections'] as $index => $section) {
            if (in_array($index, $sectionIndexes, true)) {
                $sections[] = $section;
            }
        }

        return DB::transaction(function () use ($import, $user, $draft, $sections, $includePersonal, $target, $title, $locale): Resume {
            if ($target === null) {
                $resume = $user->resumes()->create([
                    'title' => $title ?: __('Imported CV'),
                    'default_locale' => $locale,
                    'enabled_locales' => [$locale],
                ]);
                $resume->personal()->create([
                    'first_name' => $draft['personal']['first_name'] ?: (preg_split('/\s+/', trim($user->name), 2)[0] ?? null),
                    'last_name' => $draft['personal']['first_name'] !== '' ? $draft['personal']['last_name'] : (preg_split('/\s+/', trim($user->name), 2)[1] ?? null),
                    'email' => $user->email,
                ]);
                $resume->load('personal');
            } else {
                $resume = $target;
                if (! in_array($locale, $resume->enabled_locales, true)) {
                    $resume->enabled_locales = [...$resume->enabled_locales, $locale];
                    $resume->save();
                }
            }

            if ($includePersonal) {
                $this->fillPersonal($resume->personal ?? $resume->personal()->create([]), $draft['personal'], $locale, overwrite: $target === null);
            }

            foreach ($sections as $section) {
                $this->addSection($resume, $section, $locale);
            }

            $resume->touch();

            $import->update([
                'status' => ResumeImportStatus::Done,
                'resume_id' => $resume->id,
                'draft' => null,
                'extracted_text' => null,
            ]);

            return $resume;
        });
    }

    /**
     * La un CV existent se completează doar câmpurile goale; la un CV nou, draftul are prioritate.
     *
     * @param  array<string, mixed>  $data
     */
    private function fillPersonal(ResumePersonal $personal, array $data, string $locale, bool $overwrite): void
    {
        foreach (['first_name', 'last_name', 'email', 'phone', 'address', 'city', 'country', 'nationality', 'birth_date'] as $field) {
            if ($data[$field] !== '' && ($overwrite || blank($personal->{$field}))) {
                $personal->{$field} = $data[$field];
            }
        }

        if ($data['headline'] !== '' && ($overwrite || blank($personal->getTranslation('headline', $locale, false)))) {
            $personal->setTranslation('headline', $locale, $data['headline']);
        }

        $links = $personal->links ?? [];
        foreach ($data['links'] as $link) {
            if (count($links) < 6 && ! in_array($link['url'], array_column($links, 'url'), true)) {
                $links[] = $link;
            }
        }
        $personal->links = $links;

        $personal->save();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function addSection(Resume $resume, array $data, string $locale): void
    {
        $type = ResumeSectionType::from($data['type']);

        $section = $type->isRepeatable()
            ? null
            : ResumeSection::where('resume_id', $resume->id)->where('type', $type->value)->first();

        $section ??= $resume->addSection($type, $type === ResumeSectionType::Custom ? $data['title'] : null, $locale);

        // Rezumatul are un singur element: se completează textul dacă lipsește în limba importului.
        if ($type->isSingleItem()) {
            $existing = ResumeItem::where('section_id', $section->id)->orderBy('position')->first();
            if ($existing !== null) {
                if (blank($existing->getTranslation('description', $locale, false))) {
                    $existing->setTranslation('description', $locale, $data['items'][0]['description']);
                    $existing->save();
                }

                return;
            }
        }

        $position = (int) ResumeItem::where('section_id', $section->id)->max('position');

        foreach ($data['items'] as $itemData) {
            $item = new ResumeItem;
            $item->section_id = $section->id;
            $item->position = ++$position;

            foreach (ImportDraft::ITEM_TEXT_FIELDS as $field) {
                if ($itemData[$field] !== '') {
                    $item->setTranslation($field, $locale, $itemData[$field]);
                }
            }

            $item->meta = $this->meta($type, $itemData);
            $item->start_date = $itemData['start'] !== '' ? CarbonImmutable::parse($itemData['start'].'-01') : null;
            $item->end_date = $itemData['end'] !== '' ? CarbonImmutable::parse($itemData['end'].'-01') : null;
            $item->is_current = $itemData['current'];
            $item->save();
        }
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    private function meta(ResumeSectionType $type, array $item): ?array
    {
        $meta = [];

        if ($item['url'] !== '') {
            $meta['url'] = $item['url'];
        }

        if ($item['level'] !== '') {
            $meta['level'] = $item['level'];
        }

        if ($type->hasField('cefr')) {
            if ($item['native']) {
                $meta['native'] = true;
            } elseif ($item['cefr'] !== '') {
                // Un singur nivel importat → aceeași valoare pe toate cele 5 competențe Europass.
                $meta['cefr'] = array_fill_keys(array_keys(LanguageLevel::skills()), $item['cefr']);
            }
        }

        if ($type->hasField('categories')) {
            $categories = DrivingLicenceCategory::parse($item['title'].' '.$item['description']);
            if ($categories !== []) {
                $meta['categories'] = $categories;
            }
        }

        return $meta === [] ? null : $meta;
    }
}
