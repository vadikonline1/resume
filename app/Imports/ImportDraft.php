<?php

namespace App\Imports;

use App\Enums\LanguageLevel;
use App\Enums\Locale;
use App\Enums\ResumeSectionType;
use App\Enums\SkillLevel;

/**
 * Formatul comun al unui draft de import, indiferent de sursă (arhivă LinkedIn, Europass, parser, AI):
 *
 *   locale:   ro|ru|en
 *   personal: first_name, last_name, headline, email, phone, address, city, country, nationality, birth_date,
 *             links: [{label, url}]
 *   sections: [{type, title, items: [{title, subtitle, location, description, start, end, current,
 *                                     url, level, cefr, native}]}]
 *
 * normalize() curăță orice intrare (inclusiv răspunsul AI-ului sau formularul de verificare):
 * tipuri cunoscute, doar câmpurile permise de tip, lungimi maxime, date „YYYY-MM”, URL-uri http(s).
 */
class ImportDraft
{
    public const PERSONAL_FIELDS = ['first_name', 'last_name', 'headline', 'email', 'phone', 'address', 'city', 'country', 'nationality', 'birth_date'];

    public const ITEM_TEXT_FIELDS = ['title', 'subtitle', 'location', 'description'];

    private const MAX_SECTIONS = 30;

    private const MAX_ITEMS = 100;

    private const MAX_LINKS = 6;

    /** @var array<string, int> */
    private const LIMITS = [
        'title' => 150, 'subtitle' => 150, 'location' => 150, 'description' => 3000, 'url' => 255,
        'first_name' => 100, 'last_name' => 100, 'headline' => 150, 'email' => 255, 'phone' => 50,
        'address' => 255, 'city' => 100, 'country' => 100, 'nationality' => 100, 'birth_date' => 10,
        'section_title' => 120,
    ];

    /**
     * Un draft gol, cu toate cheile.
     *
     * @return array{locale: string, personal: array<string, mixed>, sections: list<array<string, mixed>>}
     */
    public static function empty(string $locale = 'en'): array
    {
        return self::normalize(['locale' => $locale]);
    }

    /**
     * @param  array<mixed>  $draft
     * @return array{locale: string, personal: array<string, mixed>, sections: list<array<string, mixed>>}
     */
    public static function normalize(array $draft): array
    {
        $locale = is_string($draft['locale'] ?? null) && in_array($draft['locale'], Locale::values(), true)
            ? $draft['locale']
            : 'en';

        return [
            'locale' => $locale,
            'personal' => self::personal(is_array($draft['personal'] ?? null) ? $draft['personal'] : []),
            'sections' => self::sections(is_array($draft['sections'] ?? null) ? $draft['sections'] : []),
        ];
    }

    /**
     * Numărul de elemente din draft (pentru mesaje și teste).
     *
     * @param  array{sections: list<array<string, mixed>>}  $draft
     */
    public static function itemCount(array $draft): int
    {
        return array_sum(array_map(fn (array $section): int => count($section['items']), $draft['sections']));
    }

    /**
     * @param  array<mixed>  $personal
     * @return array<string, mixed>
     */
    private static function personal(array $personal): array
    {
        $result = [];

        foreach (self::PERSONAL_FIELDS as $field) {
            $result[$field] = self::text($personal[$field] ?? '', self::LIMITS[$field], multiline: false);
        }

        if ($result['email'] !== '' && filter_var($result['email'], FILTER_VALIDATE_EMAIL) === false) {
            $result['email'] = '';
        }

        // Telefonul: doar cifre, spații și + ( ) - . (ca în editorul CV-ului).
        $result['phone'] = trim(preg_replace('/[^0-9+()\-.\s]/', '', $result['phone']) ?? '');
        if (strlen($result['phone']) < 5) {
            $result['phone'] = '';
        }

        if ($result['birth_date'] !== '' && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $result['birth_date'])) {
            $result['birth_date'] = '';
        }

        $links = [];
        foreach (is_array($personal['links'] ?? null) ? $personal['links'] : [] as $link) {
            $url = self::url(is_array($link) ? ($link['url'] ?? '') : $link);
            if ($url === '' || in_array($url, array_column($links, 'url'), true)) {
                continue;
            }

            $label = self::text(is_array($link) ? ($link['label'] ?? '') : '', 50, multiline: false);
            $links[] = ['label' => $label !== '' ? $label : self::labelFor($url), 'url' => $url];

            if (count($links) >= self::MAX_LINKS) {
                break;
            }
        }
        $result['links'] = $links;

        return $result;
    }

    /**
     * @param  array<mixed>  $sections
     * @return list<array<string, mixed>>
     */
    private static function sections(array $sections): array
    {
        // Secțiunile se adună separat (metadate + elemente), indexate la fel; cele unice se unesc după tip.
        /** @var array<string, int> $byType */
        $byType = [];
        /** @var list<array{type: string, title: string}> $heads */
        $heads = [];
        /** @var list<list<array<string, mixed>>> $itemLists */
        $itemLists = [];

        foreach ($sections as $section) {
            if (! is_array($section)) {
                continue;
            }

            $type = ResumeSectionType::tryFrom(is_string($section['type'] ?? null) ? $section['type'] : '');
            if ($type === null) {
                continue;
            }

            $items = [];
            foreach (is_array($section['items'] ?? null) ? $section['items'] : [] as $item) {
                if (is_array($item) && ($clean = self::item($type, $item)) !== null) {
                    $items[] = $clean;
                }
            }

            if ($items === []) {
                continue;
            }

            // Secțiunile unice (tot în afară de „custom”) se unesc dacă apar de mai multe ori.
            if (! $type->isRepeatable() && isset($byType[$type->value])) {
                $index = $byType[$type->value];
                $itemLists[$index] = array_merge($itemLists[$index], $items);

                continue;
            }

            $title = self::text($section['title'] ?? '', self::LIMITS['section_title'], multiline: false);
            if ($type === ResumeSectionType::Custom && $title === '') {
                $title = (string) __('Other');
            }

            $heads[] = ['type' => $type->value, 'title' => $title];
            $itemLists[] = $items;
            $byType[$type->value] = count($heads) - 1;

            if (count($heads) >= self::MAX_SECTIONS) {
                break;
            }
        }

        $result = [];
        foreach ($heads as $index => $head) {
            $items = array_slice($itemLists[$index], 0, self::MAX_ITEMS);

            // Rezumatul are un singur element: textele se unesc.
            if ($head['type'] === ResumeSectionType::Summary->value && count($items) > 1) {
                $items[0]['description'] = self::text(implode("\n\n", array_column($items, 'description')), self::LIMITS['description']);
                $items = [$items[0]];
            }

            $result[] = $head + ['items' => $items];
        }

        return $result;
    }

    /**
     * @param  array<mixed>  $item
     * @return array<string, mixed>|null
     */
    private static function item(ResumeSectionType $type, array $item): ?array
    {
        $clean = [
            'title' => '', 'subtitle' => '', 'location' => '', 'description' => '',
            'start' => '', 'end' => '', 'current' => false, 'url' => '', 'level' => '', 'cefr' => '', 'native' => false,
        ];

        foreach (self::ITEM_TEXT_FIELDS as $field) {
            if ($type->hasField($field)) {
                $clean[$field] = self::text($item[$field] ?? '', self::LIMITS[$field], multiline: $field === 'description');
            }
        }

        if ($type === ResumeSectionType::DrivingLicence) {
            // În editor categoriile se aleg cu bife; din import vin ca text („B, C1”), parsat la aplicare.
            $clean['title'] = self::text($item['title'] ?? '', self::LIMITS['title'], multiline: false);
        }

        if ($type->hasField('dates')) {
            $clean['start'] = DateParser::normalize($item['start'] ?? '');
            $clean['current'] = (bool) filter_var($item['current'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $clean['end'] = $clean['current'] ? '' : DateParser::normalize($item['end'] ?? '');

            if ($clean['start'] !== '' && $clean['end'] !== '' && $clean['end'] < $clean['start']) {
                [$clean['start'], $clean['end']] = [$clean['end'], $clean['start']];
            }
        }

        if ($type->hasField('url')) {
            $clean['url'] = self::url($item['url'] ?? '');
        }

        if ($type->hasField('level')) {
            $level = is_string($item['level'] ?? null) ? strtolower($item['level']) : '';
            $clean['level'] = SkillLevel::tryFrom($level)->value ?? '';
        }

        if ($type->hasField('cefr')) {
            $clean['native'] = (bool) filter_var($item['native'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $cefr = is_string($item['cefr'] ?? null) ? strtoupper(trim($item['cefr'])) : '';
            $clean['cefr'] = $clean['native'] ? '' : (LanguageLevel::tryFrom($cefr)->value ?? '');
        }

        $hasContent = false;
        foreach (['title', 'subtitle', 'description'] as $field) {
            $hasContent = $hasContent || $clean[$field] !== '';
        }

        return $hasContent ? $clean : null;
    }

    public static function text(mixed $value, int $limit, bool $multiline = true): string
    {
        if (! is_string($value) && ! is_int($value) && ! is_float($value)) {
            return '';
        }

        $value = (string) $value;
        if (! mb_check_encoding($value, 'UTF-8')) {
            $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
        }

        // Fără caractere de control și fără HTML (Europass și AI-ul pot trimite <p>, <br/>).
        $value = preg_replace('/<br\s*\/?>|<\/p>|<\/li>/i', "\n", $value) ?? '';
        $value = strip_tags($value);
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = preg_replace('/[^\P{C}\n\t]/u', '', $value) ?? '';
        $value = str_replace("\t", ' ', $value);

        if ($multiline) {
            $lines = array_map(fn (string $line): string => trim(preg_replace('/ {2,}/', ' ', $line) ?? ''), explode("\n", $value));
            $value = trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)) ?? '');
        } else {
            $value = trim(preg_replace('/\s+/u', ' ', $value) ?? '');
        }

        return mb_substr($value, 0, $limit);
    }

    public static function url(mixed $value): string
    {
        $url = self::text($value, self::LIMITS['url'], multiline: false);
        $url = preg_replace('/\s*\((?:linkedin|personal|portfolio|company|blog|other|rss)\)\s*$/i', '', $url) ?? '';

        if ($url === '') {
            return '';
        }

        if (! preg_match('#^https?://#i', $url)) {
            $url = 'https://'.$url;
        }

        $host = parse_url($url, PHP_URL_HOST);

        return filter_var($url, FILTER_VALIDATE_URL) !== false && is_string($host) && str_contains($host, '.') ? $url : '';
    }

    private static function labelFor(string $url): string
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return match (true) {
            str_contains($host, 'linkedin.') => 'LinkedIn',
            str_contains($host, 'github.') => 'GitHub',
            str_contains($host, 'gitlab.') => 'GitLab',
            str_contains($host, 't.me') || str_contains($host, 'telegram.') => 'Telegram',
            default => preg_replace('/^www\./', '', $host) ?: 'Website',
        };
    }
}
