<?php

namespace App\Resumes;

use App\Enums\LanguageLevel;
use App\Enums\ResumeSectionType;
use App\Enums\SkillLevel;
use App\Models\Resume;
use App\Models\ResumeItem;
use App\Models\ResumeSection;
use Illuminate\Support\Facades\Storage;

/**
 * Datele CV-ului pregătite pentru șabloane, într-o singură limbă.
 *
 * Toate șabloanele (HTML și PDF) primesc doar acest obiect: câmpurile ascunse de confidențialitate
 * nu ajung deloc aici, deci nici în HTML sau PDF. Etichetele se traduc în limba CV-ului,
 * de aceea obiectul se construiește prin ResumeRenderer (care setează limba).
 *
 * @phpstan-type Contact array{type: string, label: string, value: string, href: string|null}
 * @phpstan-type Link array{label: string, url: string}
 * @phpstan-type Item array{title: string, subtitle: string, location: string, period: string, url: string|null, description: string, level: string|null, native: bool, cefr: array<string, string>, summary_level: string|null}
 * @phpstan-type Section array{type: string, kind: string, title: string, items: list<Item>}
 */
final class ResumeViewModel
{
    /** Secțiunile puse în bara laterală de șabloanele cu două coloane. */
    public const SIDE_TYPES = ['languages', 'digital_skills', 'skills', 'driving_licence', 'hobbies'];

    /**
     * @param  list<Contact>  $contacts
     * @param  list<Link>  $links
     * @param  list<Section>  $sections
     * @param  array<string, string>  $skillLabels
     */
    public function __construct(
        public readonly string $locale,
        public readonly string $template,
        public readonly ?string $accent,
        public readonly string $name,
        public readonly string $headline,
        public readonly ?string $photoPath,
        public readonly array $contacts,
        public readonly array $links,
        public readonly array $sections,
        public readonly array $skillLabels,
        public readonly string $motherTongueLabel,
        public ?string $photoSrc = null,
    ) {}

    /**
     * @param  array<string, mixed>|null  $privacy  null = proprietarul (date complete); altfel setările din §6
     */
    public static function make(Resume $resume, string $locale, ?string $template = null, ?string $color = null, ?array $privacy = null): self
    {
        $resume->loadMissing(['personal', 'sections.items']);
        $template = ResumeTemplates::resolve($template ?? $resume->template_key);
        $show = fn (string $key, bool $default = false): bool => $privacy === null || (bool) ($privacy[$key] ?? $default);

        $personal = $resume->personal;
        $default = $resume->default_locale;
        // Câmp netradus: textul din limba principală (implicit) sau nimic (setarea „hide”, docs/PLAN.md §7).
        $fallback = ! $resume->hidesUntranslated() || $locale === $default;

        $headline = '';
        $name = '';
        $contacts = [];
        $links = [];

        if ($personal) {
            $headline = (string) ($personal->getTranslation('headline', $locale, false) ?: ($fallback ? $personal->getTranslation('headline', $default, false) : ''));

            $lastName = (string) $personal->last_name;
            if (! $show('show_last_name', true) && $lastName !== '') {
                $lastName = mb_substr($lastName, 0, 1).'.';
            }
            $name = trim($personal->first_name.' '.$lastName);

            if ($personal->email && $show('show_email')) {
                $contacts[] = self::contact('email', __('Email'), $personal->email, 'mailto:'.$personal->email);
            }
            if ($personal->phone && $show('show_phone')) {
                $contacts[] = self::contact('phone', __('Phone'), $personal->phone, 'tel:'.preg_replace('/[^\d+]/', '', $personal->phone));
            }
            if ($personal->address && $show('show_address')) {
                $contacts[] = self::contact('address', __('Address'), $personal->address);
            }
            $place = collect([$personal->city, $personal->country])->filter()->join(', ');
            if ($place !== '') {
                $contacts[] = self::contact('location', __('Location'), $place);
            }
            if ($personal->birth_date && $show('show_birth_date')) {
                $contacts[] = self::contact('birth_date', __('Date of birth'), $personal->birth_date);
            }
            if ($personal->nationality) {
                $contacts[] = self::contact('nationality', __('Nationality'), $personal->nationality);
            }

            foreach ($personal->links ?? [] as $link) {
                $url = $link['url'];
                if (self::safeUrl($url)) {
                    $links[] = ['label' => $link['label'] ?: (string) (parse_url($url, PHP_URL_HOST) ?: $url), 'url' => $url];
                }
            }
        }

        $photoPath = null;
        if ($resume->photo_path && $show('show_photo', true) && Storage::disk('local')->exists($resume->photo_path)) {
            $photoPath = $resume->photo_path;
        }

        $sections = [];
        foreach ($resume->sections as $section) {
            $section->setRelation('resume', $resume);
            if (! $section->is_visible || $section->items->isEmpty()) {
                continue;
            }

            $items = array_values($section->items->map(function (ResumeItem $item) use ($section) {
                $item->setRelation('section', $section);

                return $item;
            })->map(fn (ResumeItem $item) => self::item($item, $locale, $fallback))
                // Fără fallback, un element al cărui câmp principal nu e tradus nu apare deloc.
                ->filter(fn (array $item) => $fallback || $item[$section->type->hasField('title') ? 'title' : 'description'] !== '')
                ->filter(fn (array $item) => $item['title'] !== '' || $item['description'] !== '' || $item['subtitle'] !== '')
                ->values()->all());

            if ($items === []) {
                continue;
            }

            $sections[] = [
                'type' => $section->type->value,
                'kind' => self::kind($section),
                'title' => $section->displayTitle($locale),
                'items' => $items,
            ];
        }

        return new self(
            locale: $locale,
            template: $template,
            accent: ResumeTemplates::color($template, $color ?? $resume->template_color),
            name: $name !== '' ? $name : (string) __('Your name'),
            headline: $headline,
            photoPath: $photoPath,
            contacts: $contacts,
            links: $links,
            sections: $sections,
            skillLabels: LanguageLevel::skills(),
            motherTongueLabel: (string) __('Mother tongue'),
        );
    }

    /**
     * Secțiunile din coloana principală sau din bara laterală (șabloanele cu două coloane).
     *
     * @return list<Section>
     */
    public function sectionsFor(string $column): array
    {
        return array_values(array_filter(
            $this->sections,
            fn (array $section) => in_array($section['type'], self::SIDE_TYPES, true) === ($column === 'side'),
        ));
    }

    /**
     * Contactele fără cele de identitate (naționalitate, data nașterii), pentru antetele compacte.
     *
     * @param  list<string>  $types
     * @return list<Contact>
     */
    public function contactsOf(array $types): array
    {
        return array_values(array_filter($this->contacts, fn (array $contact) => in_array($contact['type'], $types, true)));
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/u', trim($this->name)) ?: [];

        return mb_strtoupper(implode('', array_map(fn (string $part) => mb_substr($part, 0, 1), array_slice($parts, 0, 2))));
    }

    /**
     * @return Contact
     */
    private static function contact(string $type, mixed $label, string $value, ?string $href = null): array
    {
        return ['type' => $type, 'label' => (string) $label, 'value' => $value, 'href' => $href];
    }

    private static function safeUrl(string $url): bool
    {
        return (bool) preg_match('#^https?://[^\s<>"]+$#i', $url);
    }

    private static function kind(ResumeSection $section): string
    {
        return match ($section->type) {
            ResumeSectionType::Languages => 'languages',
            ResumeSectionType::DigitalSkills, ResumeSectionType::DrivingLicence => 'tags',
            ResumeSectionType::Summary => 'text',
            default => 'entries',
        };
    }

    /**
     * @return Item
     */
    private static function item(ResumeItem $item, string $locale, bool $fallback = true): array
    {
        $url = (string) $item->metaValue('url');
        $level = SkillLevel::tryFrom((string) $item->metaValue('level'));

        /** @var array<string, string> $cefr */
        $cefr = array_filter(
            array_intersect_key((array) ($item->metaValue('cefr') ?? []), LanguageLevel::skills()),
            fn ($value) => is_string($value) && LanguageLevel::tryFrom($value) !== null,
        );

        $levels = array_values(array_unique($cefr));
        sort($levels);
        $summary = match (count($levels)) {
            0 => null,
            1 => $levels[0],
            default => $levels[0].'–'.end($levels),
        };

        return [
            'title' => $item->text('title', $locale, $fallback),
            'subtitle' => $item->text('subtitle', $locale, $fallback),
            'location' => $item->text('location', $locale, $fallback),
            'period' => $item->period(),
            'url' => self::safeUrl($url) ? $url : null,
            'description' => $item->text('description', $locale, $fallback),
            'level' => $level?->label(),
            'native' => (bool) $item->metaValue('native'),
            'cefr' => $cefr,
            'summary_level' => $summary,
        ];
    }
}
