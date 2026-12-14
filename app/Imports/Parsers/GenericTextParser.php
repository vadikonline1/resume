<?php

namespace App\Imports\Parsers;

use App\Imports\DateParser;
use App\Imports\LocaleDetector;

/**
 * Parserul euristic pentru textul unui CV (PDF obișnuit, în română, rusă sau engleză):
 * titluri de secțiuni cunoscute, perioade, email, telefon, linkuri. Rezultatul se verifică de persoană.
 */
class GenericTextParser
{
    private const EMAIL = '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i';

    private const URL = '#\b(?:https?://|www\.)[^\s|,;<>()]+|\b(?:linkedin\.com/in|github\.com|gitlab\.com|behance\.net|dribbble\.com)/[^\s|,;<>()]+#i';

    private const PHONE = '/(?<![\w.])(?:\+|00)?\d[\d\s().\-]{6,}\d(?![\w.])/';

    private const BULLET = '/^[•·●▪◦‣\-–*]\s*/u';

    private const DATED_TYPES = ['experience', 'education', 'volunteering', 'projects', 'certificates', 'custom'];

    /**
     * @return array<string, mixed>
     */
    public function parse(string $text): array
    {
        $lines = $this->lines($text);
        [$preamble, $blocks] = $this->blocks($lines);

        $personalLines = $preamble;
        $sections = [];

        foreach ($blocks as $block) {
            if ($block['type'] === 'personal') {
                $personalLines = array_merge($personalLines, $block['lines']);

                continue;
            }

            $section = $this->section($block['type'], $block['heading'], $block['lines']);
            if ($section !== null) {
                $sections[] = $section;
            }
        }

        return [
            'locale' => LocaleDetector::detect($text),
            'personal' => $this->personal($personalLines),
            'sections' => $sections,
        ];
    }

    /**
     * @return list<string>
     */
    public function lines(string $text): array
    {
        $lines = array_map('trim', explode("\n", PdfDocument::cleanText($text)));

        return array_values(array_filter($lines, fn (string $line): bool => $line !== ''));
    }

    /**
     * Împarte rândurile după titlurile de secțiuni recunoscute.
     *
     * @param  list<string>  $lines
     * @return array{0: list<string>, 1: list<array{type: string, heading: string, lines: list<string>}>}
     */
    public function blocks(array $lines): array
    {
        $preamble = [];
        $blocks = [];
        $current = null;

        foreach ($lines as $line) {
            $type = SectionHeadings::match($line);

            if ($type !== null) {
                if ($current !== null) {
                    $blocks[] = $current;
                }
                $current = ['type' => $type, 'heading' => trim($line, " :\t"), 'lines' => []];

                continue;
            }

            if ($current === null) {
                $preamble[] = $line;
            } else {
                $current['lines'][] = $line;
            }
        }

        if ($current !== null) {
            $blocks[] = $current;
        }

        return [$preamble, $blocks];
    }

    /**
     * @param  list<string>  $lines
     * @return array<string, mixed>|null
     */
    public function section(string $type, string $heading, array $lines): ?array
    {
        if ($lines === []) {
            return null;
        }

        $items = match (true) {
            $type === 'summary' => [['description' => implode("\n", $lines)]],
            $type === 'languages' => $this->languages($lines),
            in_array($type, ['skills', 'digital_skills', 'hobbies'], true) => $this->listItems($lines),
            $type === 'driving_licence' => [['title' => trim(preg_replace('/^(?:categor(?:y|ies|ia|ii)|категори[яи])\s*:?\s*/iu', '', implode(', ', $lines)) ?? '')]],
            $type === 'references' => [['title' => $lines[0], 'description' => implode("\n", array_slice($lines, 1))]],
            in_array($type, self::DATED_TYPES, true) => $this->entries($lines),
            default => [],
        };

        if ($items === []) {
            return null;
        }

        return ['type' => $type, 'title' => $type === 'custom' ? $heading : '', 'items' => $items];
    }

    /**
     * Elemente cu perioade (experiență, studii...). Rândul cu perioada e „ancora”; titlul și organizația
     * sunt pe rândul (rândurile) de dinainte sau, dacă lipsesc, pe cele de după.
     *
     * @param  list<string>  $lines
     * @return list<array<string, mixed>>
     */
    public function entries(array $lines): array
    {
        $anchors = [];
        foreach ($lines as $index => $line) {
            if (($range = DateParser::findRange($line)) !== null) {
                $anchors[$index] = $range;
            }
        }

        if ($anchors === []) {
            return $this->undatedEntries($lines);
        }

        $indexes = array_keys($anchors);
        $plans = [];
        $boundary = 0;

        foreach ($indexes as $position => $anchor) {
            $rest = $this->stripRange($lines[$anchor], $anchors[$anchor]['match']);

            // Rândurile-antet de dinainte (max. 2; unul singur dacă are deja „titlu — organizație”).
            $header = [];
            for ($index = $anchor - 1; $index >= $boundary && count($header) < 2; $index--) {
                if (! $this->isHeaderLike($lines[$index])) {
                    break;
                }
                array_unshift($header, $lines[$index]);
                if ($this->hasSeparator($lines[$index]) || $rest !== '') {
                    break;
                }
            }

            $headerStart = $anchor - count($header);
            $bodyStart = $anchor + 1;

            // Perioada e prima: antetul e după ea.
            if ($header === [] && $rest === '') {
                $next = $indexes[$position + 1] ?? count($lines);
                for ($index = $anchor + 1; $index < $next && count($header) < 2; $index++) {
                    if (! $this->isHeaderLike($lines[$index])) {
                        break;
                    }
                    $header[] = $lines[$index];
                    $bodyStart = $index + 1;
                    if ($this->hasSeparator($lines[$index])) {
                        break;
                    }
                }
            }

            if ($rest !== '') {
                $header[] = $rest;
            }

            $plans[] = ['anchor' => $anchor, 'header' => $header, 'headerStart' => $headerStart, 'bodyStart' => $bodyStart];
            $boundary = $bodyStart;
        }

        $items = [];
        foreach ($plans as $position => $plan) {
            $bodyEnd = isset($plans[$position + 1]) ? $plans[$position + 1]['headerStart'] : count($lines);
            $body = array_slice($lines, $plan['bodyStart'], max(0, $bodyEnd - $plan['bodyStart']));

            $items[] = $this->buildItem($plan['header'], $body, $anchors[$plan['anchor']]);
        }

        return $items;
    }

    /**
     * @param  list<string>  $header
     * @param  list<string>  $body
     * @param  array{start: string, end: string, current: bool}  $range
     * @return array<string, mixed>
     */
    public function buildItem(array $header, array $body, array $range): array
    {
        [$title, $subtitle] = match (count($header)) {
            0 => ['', ''],
            1 => $this->splitTitle($header[0]),
            default => [$header[0], $header[1]],
        };

        $location = '';
        if ($body !== [] && $this->isLocation($body[0])) {
            $location = array_shift($body);
        }

        return [
            'title' => $title,
            'subtitle' => $subtitle,
            'location' => $location,
            'description' => $this->description($body),
            'start' => $range['start'],
            'end' => $range['end'],
            'current' => $range['current'],
        ];
    }

    /**
     * @param  list<string>  $lines
     * @return list<array<string, mixed>>
     */
    private function undatedEntries(array $lines): array
    {
        $items = [];

        foreach ($lines as $line) {
            $isBullet = (bool) preg_match(self::BULLET, $line);

            if (! $isBullet && $this->isHeaderLike($line) || $items === []) {
                [$title, $subtitle] = $this->splitTitle(preg_replace(self::BULLET, '', $line) ?? $line);
                $url = preg_match(self::URL, $line, $m) ? $m[0] : '';
                $items[] = ['title' => $title, 'subtitle' => $subtitle, 'url' => $url, 'description' => ''];

                continue;
            }

            $last = count($items) - 1;
            $items[$last]['description'] = trim($items[$last]['description']."\n".$line);
        }

        return $items;
    }

    /**
     * @param  list<string>  $lines
     * @return list<array<string, mixed>>
     */
    public function languages(array $lines): array
    {
        $items = [];

        foreach ($lines as $line) {
            // „Limba(i) maternă(e): Română, Rusă” / „Mother tongue(s): Romanian”
            if (preg_match('/^(.{3,40}?):\s*(.+)$/u', $line, $m) && LanguageLevels::fromText($m[1])['native']) {
                foreach (preg_split('/\s*[,;]\s*/u', $m[2]) ?: [] as $name) {
                    if (($parsed = LanguageLevels::parseLine($name)) !== null) {
                        $items[] = ['title' => $parsed['title'], 'native' => true];
                    }
                }

                continue;
            }

            foreach (preg_split('/\s*[;•·|]\s*|,\s+(?=\p{Lu})/u', $line) ?: [] as $part) {
                if (($parsed = LanguageLevels::parseLine($part)) !== null) {
                    $items[] = $parsed;
                }
            }
        }

        return $items;
    }

    /**
     * Competențe/hobby-uri: listă despărțită prin virgulă, punct și virgulă, buline sau rânduri.
     *
     * @param  list<string>  $lines
     * @return list<array<string, mixed>>
     */
    public function listItems(array $lines): array
    {
        $items = [];

        foreach ($lines as $line) {
            $line = preg_replace(self::BULLET, '', $line) ?? $line;

            foreach (preg_split('/\s*[,;•·|]\s*/u', $line) ?: [] as $part) {
                $part = trim($part, " \t.");
                if (mb_strlen($part) < 1 || mb_strlen($part) > 80) {
                    continue;
                }

                $level = $this->skillLevel($part);
                $title = trim(preg_replace('/\s*[(\[][^)\]]*[)\]]\s*$/u', '', $part) ?? $part);

                if ($title !== '' && ! in_array(mb_strtolower($title), array_map(fn (array $item): string => mb_strtolower($item['title']), $items), true)) {
                    $items[] = ['title' => $title, 'level' => $level];
                }

                if (count($items) >= 60) {
                    return $items;
                }
            }
        }

        return $items;
    }

    private function skillLevel(string $text): string
    {
        $text = mb_strtolower($text);

        return match (true) {
            (bool) preg_match('/expert|эксперт/u', $text) => 'expert',
            (bool) preg_match('/advanced|avansat|продвинут/u', $text) => 'advanced',
            (bool) preg_match('/intermediate|mediu|intermediar|средн/u', $text) => 'intermediate',
            (bool) preg_match('/basic|beginner|începător|incepator|базов|начальн/u', $text) => 'basic',
            default => '',
        };
    }

    /**
     * @param  list<string>  $lines
     * @return array<string, mixed>
     */
    public function personal(array $lines): array
    {
        $personal = ['first_name' => '', 'last_name' => '', 'headline' => '', 'email' => '', 'phone' => '', 'address' => '', 'city' => '', 'country' => '', 'nationality' => '', 'birth_date' => '', 'links' => []];
        $nameIndex = null;

        foreach ($lines as $index => $line) {
            if ($personal['email'] === '' && preg_match(self::EMAIL, $line, $m)) {
                $personal['email'] = $m[0];
            }

            if (preg_match_all(self::URL, $line, $matches)) {
                foreach ($matches[0] as $url) {
                    if (! str_contains($url, '@')) {
                        $personal['links'][] = ['url' => rtrim($url, '.')];
                    }
                }
            }

            $withoutUrls = preg_replace([self::URL, self::EMAIL], ' ', $line) ?? $line;
            if ($personal['phone'] === '' && DateParser::findRange($withoutUrls) === null && preg_match(self::PHONE, $withoutUrls, $m) && preg_match_all('/\d/', $m[0]) >= 7) {
                $personal['phone'] = trim($m[0]);
            }

            if (preg_match('/^(?:adres[ăa]|address|адрес|domiciliu)\s*:\s*(.+)$/iu', $line, $m)) {
                $personal['address'] = $m[1];
            }

            if (preg_match('/^(?:data na[șş]terii|date of birth|birth date|дата рождения)\s*:\s*(.+)$/iu', $line, $m)) {
                $personal['birth_date'] = $this->birthDate($m[1]);
            }

            if (preg_match('/^(?:na[țţ]ionalitate|cet[ăa][țţ]enie|nationality|citizenship|гражданство|национальность)\s*:\s*(.+)$/iu', $line, $m)) {
                $personal['nationality'] = $m[1];
            }

            if ($nameIndex === null && $this->looksLikeName($line)) {
                $nameIndex = $index;
                $parts = preg_split('/\s+/u', $line, 2) ?: [];
                $personal['first_name'] = $parts[0] ?? '';
                $personal['last_name'] = $parts[1] ?? '';
            }
        }

        if ($nameIndex !== null) {
            foreach (array_slice($lines, $nameIndex + 1, 3) as $line) {
                if ($this->isContactLine($line) || preg_match('/:\s/u', $line)) {
                    continue;
                }

                if ($personal['city'] === '' && $this->isLocation($line)) {
                    $parts = array_map('trim', explode(',', $line));
                    $personal['city'] = count($parts) > 1 ? $parts[0] : '';
                    $personal['country'] = (string) end($parts);
                } elseif ($personal['headline'] === '' && mb_strlen($line) <= 120) {
                    $personal['headline'] = $line;
                }
            }
        }

        return $personal;
    }

    private function birthDate(string $value): string
    {
        if (preg_match('/(\d{1,2})[.\/](\d{1,2})[.\/](\d{4})/', $value, $m)) {
            return checkdate((int) $m[2], (int) $m[1], (int) $m[3]) ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]) : '';
        }

        if (preg_match('/(\d{4})-(\d{2})-(\d{2})/', $value, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $m[0] : '';
        }

        return '';
    }

    public function looksLikeName(string $line): bool
    {
        if (mb_strlen($line) > 60 || $this->isContactLine($line) || SectionHeadings::match($line) !== null) {
            return false;
        }

        $words = preg_split('/\s+/u', trim($line)) ?: [];
        if (count($words) < 2 || count($words) > 4) {
            return false;
        }

        foreach ($words as $word) {
            // Fiecare cuvânt începe cu majusculă și conține doar litere (plus - ' .).
            if (! preg_match("/^\p{Lu}[\p{L}'’.\-]*$/u", $word)) {
                return false;
            }
        }

        return true;
    }

    private function isContactLine(string $line): bool
    {
        return (bool) preg_match(self::EMAIL, $line) || (bool) preg_match(self::URL, $line) || preg_match_all('/\d/', $line) >= 7;
    }

    public function isHeaderLike(string $line): bool
    {
        return mb_strlen($line) <= 120
            && ! preg_match(self::BULLET, $line)
            && ! preg_match('/[.;:]$/u', $line)
            && DateParser::findRange($line) === null;
    }

    public function isLocation(string $line): bool
    {
        if (mb_strlen($line) > 60 || preg_match('/\d|[.;:]$|@/u', $line) || preg_match(self::BULLET, $line)) {
            return false;
        }

        $words = count(preg_split('/\s+/u', $line) ?: []);

        return ($words <= 6 && str_contains($line, ','))
            || (bool) preg_match('/^(?:remote|la distanță|удал[её]нно|hybrid|hibrid)$/iu', $line);
    }

    private function hasSeparator(string $line): bool
    {
        return (bool) preg_match('/\s[—–|@]\s|\s(?:at|la)\s/u', $line);
    }

    /**
     * „Inginer DevOps — Cloud SRL” → [titlu, organizație].
     *
     * @return array{0: string, 1: string}
     */
    public function splitTitle(string $line): array
    {
        $parts = preg_split('/\s+(?:—|–|\||@|at|la)\s+|\s+-\s+/u', trim($line), 2) ?: [$line];

        if (count($parts) === 2) {
            return [trim($parts[0]), trim($parts[1])];
        }

        return [trim($line), ''];
    }

    private function stripRange(string $line, string $match): string
    {
        $rest = str_replace($match, '', $line);
        $rest = preg_replace('/\(\s*\)|\(\s*\d+\s*(?:years?|yrs?|months?|mos?|ani|an|luni|lună|лет|год[а]?|месяц\w*)[^)]*\)/iu', '', $rest) ?? $rest;

        return trim($rest, " \t|,·•—–-()");
    }

    /**
     * @param  list<string>  $lines
     */
    private function description(array $lines): string
    {
        return trim(implode("\n", $lines));
    }
}
