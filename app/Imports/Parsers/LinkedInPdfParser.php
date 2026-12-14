<?php

namespace App\Imports\Parsers;

use App\Imports\DateParser;
use App\Imports\LocaleDetector;

/**
 * Parser dedicat PDF-ului „More → Save to PDF” din profilul LinkedIn.
 * Structura: bara laterală (Contact, Top Skills, Languages, Certifications, Honors-Awards),
 * apoi numele, titlul profesional, localitatea și secțiunile Summary, Experience, Education.
 */
class LinkedInPdfParser
{
    /** @var list<string> */
    private const SIDEBAR = [
        'contact', 'top skills', 'languages', 'certifications', 'honors-awards', 'publications', 'patents',
        'date de contact', 'competențe principale', 'limbi', 'certificări', 'onoruri și premii', 'publicații',
        'контакты', 'основные навыки', 'языки', 'сертификаты', 'награды и премии', 'награды', 'публикации',
    ];

    /** @var list<string> */
    private const MAIN = [
        'summary', 'experience', 'education',
        'rezumat', 'experiență', 'experiența', 'studii', 'educație',
        'общие сведения', 'опыт работы', 'опыт', 'образование',
    ];

    public function __construct(private readonly GenericTextParser $generic = new GenericTextParser) {}

    /**
     * PDF-ul LinkedIn are linkul profilului și bara „Top Skills” (sau marcajul de pagină „Page 1 of N”).
     */
    public static function detect(string $text): bool
    {
        return (bool) preg_match('#linkedin\.com/in/#i', $text)
            && (bool) preg_match('/^(?:top skills|competențe principale|основные навыки|experience|experiență|опыт работы)\s*$/miu', $text);
    }

    /**
     * @return array<string, mixed>
     */
    public function parse(string $text): array
    {
        $lines = $this->generic->lines($text);
        $main = $this->firstIndex($lines, self::MAIN);

        if ($main === null) {
            return $this->generic->parse($text);
        }

        // Numele e în cele 1–4 rânduri dinaintea primei secțiuni principale.
        $nameIndex = null;
        for ($index = max(0, $main - 4); $index < $main; $index++) {
            if ($this->generic->looksLikeName($lines[$index]) && ! $this->isHeading($lines[$index], self::SIDEBAR)) {
                $nameIndex = $index;
                break;
            }
        }
        $nameIndex ??= $main;

        $sidebar = array_slice($lines, 0, $nameIndex);
        $header = array_slice($lines, $nameIndex, $main - $nameIndex);
        $body = array_slice($lines, $main);

        $personal = $this->personal($sidebar, $header);
        $sections = [];

        [, $sideBlocks] = $this->generic->blocks($sidebar);
        foreach ($sideBlocks as $block) {
            if ($block['type'] !== 'personal' && ($section = $this->generic->section($block['type'], $block['heading'], $block['lines'])) !== null) {
                $sections[] = $section;
            }
        }

        [, $mainBlocks] = $this->generic->blocks($body);
        foreach ($mainBlocks as $block) {
            $section = match ($block['type']) {
                'experience' => $this->experience($block['lines']),
                'education' => $this->education($block['lines']),
                default => $this->generic->section($block['type'], $block['heading'], $block['lines']),
            };

            if ($section !== null) {
                $sections[] = $section;
            }
        }

        // Ordinea Europass: rezumat, experiență, studii, apoi restul.
        $order = ['summary' => 0, 'experience' => 1, 'education' => 2, 'languages' => 3];
        usort($sections, fn (array $a, array $b): int => ($order[$a['type']] ?? 9) <=> ($order[$b['type']] ?? 9));

        return ['locale' => LocaleDetector::detect($text), 'personal' => $personal, 'sections' => $sections];
    }

    /**
     * @param  list<string>  $sidebar
     * @param  list<string>  $header
     * @return array<string, mixed>
     */
    private function personal(array $sidebar, array $header): array
    {
        $contact = [];
        $inContact = false;
        foreach ($sidebar as $line) {
            if ($this->isHeading($line, self::SIDEBAR)) {
                $inContact = SectionHeadings::match($line) === 'personal';

                continue;
            }
            if ($inContact) {
                $contact[] = $line;
            }
        }

        $personal = $this->generic->personal($contact);

        // „ana.example.com (Personal)”, „www.linkedin.com/in/ana (LinkedIn)”
        foreach ($contact as $line) {
            if (preg_match('/^(\S+\.\S+)\s*\((LinkedIn|Personal|Company|Portfolio|Blog|Other|RSS)\)$/i', $line, $m) && ! str_contains($m[1], '@')) {
                $personal['links'][] = ['label' => $m[2] === 'LinkedIn' ? 'LinkedIn' : '', 'url' => $m[1]];
            }
        }

        $name = preg_split('/\s+/u', $header[0] ?? '', 2) ?: [];
        $personal['first_name'] = $name[0] ?? '';
        $personal['last_name'] = $name[1] ?? '';
        $personal['headline'] = $header[1] ?? '';

        $location = $header[2] ?? '';
        if ($location !== '') {
            $parts = array_map('trim', explode(',', $location));
            $personal['city'] = count($parts) > 1 ? $parts[0] : '';
            $personal['country'] = (string) end($parts);
        }

        return $personal;
    }

    /**
     * Experiența LinkedIn: „Companie / Funcție / Perioadă (durată) / Localitate / descriere”.
     * Mai multe funcții la aceeași companie: „Companie / durata totală / Funcție / Perioadă...”.
     *
     * @param  list<string>  $lines
     * @return array<string, mixed>|null
     */
    private function experience(array $lines): ?array
    {
        $anchors = [];
        foreach ($lines as $index => $line) {
            if (($range = DateParser::findRange($line)) !== null) {
                $anchors[$index] = $range;
            }
        }

        if ($anchors === []) {
            return $this->generic->section('experience', '', $lines);
        }

        $plans = [];
        $boundary = 0;
        $company = '';

        foreach ($anchors as $anchor => $range) {
            $title = $anchor - 1 >= $boundary ? $lines[$anchor - 1] : '';
            $headerStart = $anchor - ($title !== '' ? 1 : 0);
            $before = $anchor - 2;

            if ($before >= $boundary && $this->isDuration($lines[$before])) {
                $company = $before - 1 >= $boundary ? $lines[$before - 1] : $company;
                $headerStart = $before - 1;
            } elseif ($before >= $boundary && $this->generic->isHeaderLike($lines[$before]) && mb_strlen($lines[$before]) <= 80) {
                $company = $lines[$before];
                $headerStart = $before;
            }

            $bodyStart = $anchor + 1;
            $location = '';
            if (isset($lines[$bodyStart]) && $this->generic->isLocation($lines[$bodyStart])) {
                $location = $lines[$bodyStart];
                $bodyStart++;
            }

            $plans[] = compact('anchor', 'range', 'title', 'company', 'location', 'headerStart', 'bodyStart');
            $boundary = $bodyStart;
        }

        $items = [];
        foreach ($plans as $position => $plan) {
            $bodyEnd = isset($plans[$position + 1]) ? $plans[$position + 1]['headerStart'] : count($lines);
            $body = array_slice($lines, $plan['bodyStart'], max(0, $bodyEnd - $plan['bodyStart']));

            $items[] = [
                'title' => $plan['title'],
                'subtitle' => $plan['company'],
                'location' => $plan['location'],
                'description' => implode("\n", $body),
                'start' => $plan['range']['start'],
                'end' => $plan['range']['end'],
                'current' => $plan['range']['current'],
            ];
        }

        return ['type' => 'experience', 'title' => '', 'items' => $items];
    }

    /**
     * Studiile LinkedIn: „Instituție / Diplomă, Domeniu · (2013 - 2017)”.
     *
     * @param  list<string>  $lines
     * @return array<string, mixed>|null
     */
    private function education(array $lines): ?array
    {
        $items = [];
        $school = null;

        foreach ($lines as $line) {
            $range = DateParser::findRange($line);
            $isDegree = $range !== null || str_contains($line, '·');

            if (! $isDegree) {
                if ($school !== null) {
                    $items[] = ['title' => $school];
                }
                $school = $line;

                continue;
            }

            $degree = trim(preg_split('/\s*·\s*|\s*\(/u', $line, 2)[0] ?? '');
            $items[] = [
                'title' => $degree !== '' ? $degree : (string) $school,
                'subtitle' => $degree !== '' ? (string) $school : '',
                'start' => $range['start'] ?? '',
                'end' => $range['end'] ?? '',
                'current' => $range['current'] ?? false,
            ];
            $school = null;
        }

        if ($school !== null) {
            $items[] = ['title' => $school];
        }

        return $items === [] ? null : ['type' => 'education', 'title' => '', 'items' => $items];
    }

    private function isDuration(string $line): bool
    {
        return (bool) preg_match('/^\d+\s*(?:years?|yrs?|ani|an|лет|года?)(?:\s+\d+\s*(?:months?|mos?|luni|lună|месяц\w*))?$|^\d+\s*(?:months?|mos?|luni|lună|месяц\w*)$/iu', $line);
    }

    /**
     * @param  list<string>  $lines
     * @param  list<string>  $headings
     */
    private function firstIndex(array $lines, array $headings): ?int
    {
        foreach ($lines as $index => $line) {
            if ($this->isHeading($line, $headings)) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $headings
     */
    private function isHeading(string $line, array $headings): bool
    {
        return in_array(mb_strtolower(trim($line)), $headings, true);
    }
}
