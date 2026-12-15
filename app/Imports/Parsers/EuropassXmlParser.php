<?php

namespace App\Imports\Parsers;

use App\Enums\Locale;
use App\Imports\DateParser;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Import exact din XML-ul atașat în PDF-urile Europass.
 * Formate: SkillsPassport v3 (editorul Europass vechi) și „Candidate” (editorul europass.eu, din 2020).
 * Elementele se caută după local-name(), deci prefixele de namespace nu contează.
 */
class EuropassXmlParser
{
    private DOMXPath $xpath;

    /**
     * Caută XML-ul Europass printre atașamentele PDF-ului.
     *
     * @param  list<string>  $attachments
     */
    public static function findXml(array $attachments): ?string
    {
        foreach ($attachments as $content) {
            $head = substr($content, 0, 4096);
            if (str_contains($head, 'SkillsPassport') || (str_contains($head, '<Candidate') && str_contains($head, 'europass'))) {
                return $content;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null draftul, sau null dacă XML-ul nu e Europass
     */
    public function parse(string $xml): ?array
    {
        $document = new DOMDocument;
        // Fără rețea și fără entități externe (XXE); textele rămân text.
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadXML($xml, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded || $document->documentElement === null) {
            return null;
        }

        $this->xpath = new DOMXPath($document);

        return match ($document->documentElement->localName) {
            'SkillsPassport' => $this->skillsPassport($document->documentElement),
            'Candidate' => $this->candidate($document->documentElement),
            default => null,
        };
    }

    // ---- SkillsPassport v3 ----

    /**
     * @return array<string, mixed>
     */
    private function skillsPassport(DOMElement $root): array
    {
        $learner = $this->first('LearnerInfo', $root) ?? $root;
        $id = $this->first('Identification', $learner);
        $address = $this->first('ContactInfo/Address/Contact', $id);

        $links = [];
        foreach ($this->all('ContactInfo/WebsiteList/Website/Contact', $id) as $node) {
            $links[] = ['url' => $node->textContent];
        }

        $birth = $this->first('Demographics/Birthdate', $id);
        $birthDate = '';
        if ($birth instanceof DOMElement && $birth->getAttribute('year') !== '') {
            $month = (int) ltrim($birth->getAttribute('month'), '-') ?: 1;
            $day = (int) ltrim($birth->getAttribute('day'), '-') ?: 1;
            $birthDate = sprintf('%04d-%02d-%02d', (int) $birth->getAttribute('year'), $month, $day);
        }

        $sections = [];

        $headline = $this->value('Headline/Description/Label', $learner);

        $experience = [];
        foreach ($this->all('WorkExperienceList/WorkExperience', $learner) as $node) {
            $experience[] = [
                'title' => $this->value('Position/Label', $node),
                'subtitle' => $this->value('Employer/Name', $node),
                'location' => $this->joinNonEmpty([
                    $this->value('Employer/ContactInfo/Address/Contact/Municipality', $node),
                    $this->value('Employer/ContactInfo/Address/Contact/Country/Label', $node),
                ]),
                'description' => $this->value('Activities', $node),
            ] + $this->v3Period($node);
        }
        $sections[] = ['type' => 'experience', 'items' => $experience];

        $education = [];
        foreach ($this->all('EducationList/Education', $learner) as $node) {
            $education[] = [
                'title' => $this->value('Title', $node),
                'subtitle' => $this->value('Organisation/Name', $node),
                'location' => $this->joinNonEmpty([
                    $this->value('Organisation/ContactInfo/Address/Contact/Municipality', $node),
                    $this->value('Organisation/ContactInfo/Address/Contact/Country/Label', $node),
                ]),
                'description' => $this->value('Activities', $node),
            ] + $this->v3Period($node);
        }
        $sections[] = ['type' => 'education', 'items' => $education];

        $languages = [];
        foreach ($this->all('Skills/Linguistic/MotherTongueList/MotherTongue', $learner) as $node) {
            $languages[] = ['title' => $this->languageName($node), 'native' => true];
        }
        foreach ($this->all('Skills/Linguistic/ForeignLanguageList/ForeignLanguage', $learner) as $node) {
            $languages[] = ['title' => $this->languageName($node), 'cefr' => $this->overallCefr([
                $this->value('ProficiencyLevel/Listening', $node),
                $this->value('ProficiencyLevel/Reading', $node),
                $this->value('ProficiencyLevel/SpokenInteraction', $node),
                $this->value('ProficiencyLevel/SpokenProduction', $node),
                $this->value('ProficiencyLevel/Writing', $node),
            ])];
        }
        $sections[] = ['type' => 'languages', 'items' => $languages];

        $digital = $this->value('Skills/Computer/Description', $learner);
        if ($digital !== '') {
            $sections[] = ['type' => 'digital_skills', 'items' => array_map(
                fn (string $skill): array => ['title' => $skill],
                $this->splitList($digital),
            )];
        }

        $skills = [];
        foreach (['Communication', 'Organisational', 'JobRelated', 'Other'] as $kind) {
            $text = $this->value('Skills/'.$kind.'/Description', $learner);
            if ($text !== '') {
                $skills[] = ['title' => __(match ($kind) {
                    'Communication' => 'Communication skills',
                    'Organisational' => 'Organisational skills',
                    'JobRelated' => 'Job-related skills',
                    default => 'Other skills',
                }), 'description' => $text];
            }
        }
        $sections[] = ['type' => 'skills', 'items' => $skills];

        $licences = array_map(fn (DOMNode $node): string => trim($node->textContent), $this->all('Skills/Driving/Description/Licence', $learner));
        if ($licences !== []) {
            $sections[] = ['type' => 'driving_licence', 'items' => [['title' => implode(', ', $licences)]]];
        }

        $locale = strtolower(substr($root->getAttribute('locale'), 0, 2));

        return [
            'locale' => in_array($locale, Locale::values(), true) ? $locale : 'en',
            'personal' => [
                'first_name' => $this->value('PersonName/FirstName', $id),
                'last_name' => $this->value('PersonName/Surname', $id),
                'headline' => $headline,
                'email' => $this->value('ContactInfo/Email/Contact', $id),
                'phone' => $this->value('ContactInfo/TelephoneList/Telephone/Contact', $id),
                'address' => $this->value('AddressLine', $address),
                'city' => $this->value('Municipality', $address),
                'country' => $this->value('Country/Label', $address),
                'nationality' => $this->value('Demographics/NationalityList/Nationality/Label', $id),
                'birth_date' => $birthDate,
                'links' => $links,
            ],
            'sections' => $sections,
        ];
    }

    /**
     * @return array{start: string, end: string, current: bool}
     */
    private function v3Period(DOMNode $node): array
    {
        $date = function (?DOMNode $element): string {
            if (! $element instanceof DOMElement || $element->getAttribute('year') === '') {
                return '';
            }

            $month = (int) ltrim($element->getAttribute('month'), '-') ?: 1;

            return sprintf('%04d-%02d', (int) $element->getAttribute('year'), $month);
        };

        $current = strtolower($this->value('Period/Current', $node)) === 'true';

        return [
            'start' => $date($this->first('Period/From', $node)),
            'end' => $current ? '' : $date($this->first('Period/To', $node)),
            'current' => $current,
        ];
    }

    private function languageName(DOMNode $node): string
    {
        $label = $this->value('Description/Label', $node);

        return $label !== '' ? mb_convert_case($label, MB_CASE_TITLE) : strtoupper($this->value('Description/Code', $node));
    }

    // ---- Candidate (europass.eu) ----

    /**
     * @return array<string, mixed>
     */
    private function candidate(DOMElement $root): array
    {
        $person = $this->first('CandidatePerson', $root);
        $profile = $this->first('CandidateProfile', $root);

        $email = $phone = $city = $country = $address = '';
        $links = [];
        foreach ($this->all('Communication', $person) as $node) {
            $channel = strtolower($this->value('ChannelCode', $node));
            $uri = $this->value('URI', $node);

            // Linkurile (LinkedIn, Telegram, site) vin fie din canalul „Web”, fie din „Social Media”/„InstantMessage”.
            match (true) {
                $channel === 'email' => $email = $email ?: $uri,
                str_contains($channel, 'telephone') || $channel === 'phone' => $phone = $phone ?: $this->phoneNumber($node),
                $uri !== '' && ($channel === 'web' || $this->isHttpUrl($uri)) => $links[] = ['url' => $uri],
                default => null,
            };

            if ($this->first('Address', $node)) {
                $city = $city ?: $this->value('Address/CityName', $node);
                $country = $country ?: strtoupper($this->value('Address/CountryCode', $node));
                $address = $address ?: $this->joinNonEmpty([$this->value('Address/AddressLine', $node), $this->value('Address/PostalCode', $node)]);
            }
        }

        $experience = [];
        foreach ($this->all('EmploymentHistory/EmployerHistory', $profile) as $employer) {
            $location = $this->joinNonEmpty([
                $this->value('OrganizationContact/Communication/Address/CityName', $employer),
                strtoupper($this->value('OrganizationContact/Communication/Address/CountryCode', $employer)),
            ]);

            foreach ($this->all('PositionHistory', $employer) as $position) {
                $experience[] = [
                    'title' => $this->value('PositionTitle', $position),
                    'subtitle' => $this->value('OrganizationName', $employer),
                    'location' => $location,
                    'description' => $this->htmlLines($this->value('Description', $position)),
                ] + $this->candidatePeriod($this->first('EmploymentPeriod', $position));
            }
        }

        // Europass nu are câmpul „titlu profesional”: se ia funcția actuală (sau cea mai recentă) din experiență.
        $headline = '';
        foreach ($experience as $item) {
            if ($item['current'] && $item['title'] !== '') {
                $headline = $item['title'];

                break;
            }
        }
        $headline = $headline ?: ($experience[0]['title'] ?? '');

        $education = [];
        foreach ($this->all('EducationHistory/EducationOrganizationAttendance', $profile) as $node) {
            $education[] = [
                'title' => $this->value('EducationDegree/DegreeName', $node) ?: $this->value('EducationDegree/OccupationalSkillsCovered/Description', $node),
                'subtitle' => $this->value('OrganizationName', $node),
                'location' => $this->joinNonEmpty([
                    $this->value('OrganizationContact/Communication/Address/CityName', $node),
                    strtoupper($this->value('OrganizationContact/Communication/Address/CountryCode', $node)),
                ]),
                'description' => $this->htmlLines($this->value('Description', $node)),
            ] + $this->candidatePeriod($this->first('AttendancePeriod', $node));
        }

        $locale = strtolower(substr($profile instanceof DOMElement ? $profile->getAttribute('languageCode') : '', 0, 2));
        $locale = in_array($locale, Locale::values(), true) ? $locale : 'en';

        // Limba maternă e în CandidatePerson/PrimaryLanguageCode (text liber, ex. „Romana”).
        $languages = [];
        $native = $this->value('PrimaryLanguageCode', $person);
        if ($native !== '') {
            $languages[] = ['title' => $this->nativeLanguageName($native, $locale), 'native' => true];
        }

        $digital = [];
        foreach ($this->all('PersonQualifications/PersonCompetency', $profile) as $node) {
            $taxonomy = strtolower($this->value('TaxonomyID', $node));

            if ($taxonomy === 'language') {
                $levels = array_map(fn (DOMNode $score): string => trim($score->textContent), $this->all('CompetencyDimension/Score/ScoreText', $node));
                $code = strtolower($this->value('CompetencyID', $node));
                $title = $this->languageFromCode($code, $locale);

                if ($title !== '' && ! in_array($title, array_column($languages, 'title'), true)) {
                    $languages[] = [
                        'title' => $title,
                        'cefr' => $this->overallCefr($levels),
                        'native' => $levels === [],
                    ];
                }
            }
        }

        // Competențele digitale sunt în CandidateProfile/Skills (TaxonomyID Digital_Skill).
        foreach ($this->all('Skills/PersonCompetency', $profile) as $node) {
            if ($name = $this->value('CompetencyName', $node)) {
                $digital[] = ['title' => $name];
            }
        }

        $licences = [];
        foreach ($this->all('Licenses/License', $root) as $node) {
            if ($code = $this->value('LicenseTypeCode', $node)) {
                $licences[] = $code;
            }
        }

        $birth = $this->value('BirthDate', $person);
        $summary = $this->htmlLines($this->value('ExecutiveSummary', $profile));

        $sections = [];
        if ($summary !== '') {
            $sections[] = ['type' => 'summary', 'items' => [['description' => $summary]]];
        }
        $sections[] = ['type' => 'experience', 'items' => $experience];
        $sections[] = ['type' => 'education', 'items' => $education];
        $sections[] = ['type' => 'languages', 'items' => $languages];
        $sections[] = ['type' => 'digital_skills', 'items' => $digital];
        if ($licences !== []) {
            $sections[] = ['type' => 'driving_licence', 'items' => [['title' => implode(', ', array_unique($licences))]]];
        }

        return [
            'locale' => $locale,
            'personal' => [
                'first_name' => $this->value('PersonName/GivenName', $person),
                'last_name' => $this->value('PersonName/FamilyName', $person),
                'headline' => $headline,
                'email' => $email,
                'phone' => $phone,
                'address' => $address,
                'city' => $city,
                'country' => $country,
                'nationality' => strtoupper($this->value('NationalityCode', $person)),
                'birth_date' => preg_match('/^\d{4}-\d{2}-\d{2}/', $birth) ? substr($birth, 0, 10) : '',
                'links' => $links,
            ],
            'sections' => $sections,
        ];
    }

    /**
     * @return array{start: string, end: string, current: bool}
     */
    private function candidatePeriod(?DOMNode $period): array
    {
        if ($period === null) {
            return ['start' => '', 'end' => '', 'current' => false];
        }

        $current = strtolower($this->value('CurrentIndicator', $period)) === 'true';

        return [
            'start' => DateParser::parse(substr($this->value('StartDate/FormattedDateTime', $period), 0, 7)) ?? '',
            'end' => $current ? '' : (DateParser::parse(substr($this->value('EndDate/FormattedDateTime', $period), 0, 7)) ?? ''),
            'current' => $current,
        ];
    }

    private function languageFromCode(string $code, string $locale): string
    {
        if ($code === '') {
            return '';
        }

        // Numele limbii în limba CV-ului (ex. „English”, „Romanian”), cu extensia intl.
        $name = class_exists(\Locale::class) ? (string) \Locale::getDisplayLanguage($code, $locale) : '';

        return $name !== '' && $name !== $code ? mb_convert_case($name, MB_CASE_TITLE) : strtoupper($code);
    }

    // ---- utilitare ----

    /**
     * Nivelul general al unei limbi: cel mai frecvent dintre cele 5 competențe (la egalitate, cel mai mic).
     *
     * @param  list<string>  $levels
     */
    private function overallCefr(array $levels): string
    {
        $levels = array_values(array_filter(array_map('strtoupper', $levels), fn (string $level): bool => (bool) preg_match('/^[ABC][12]$/', $level)));
        if ($levels === []) {
            return '';
        }

        $counts = array_count_values($levels);
        ksort($counts);
        arsort($counts);

        return (string) array_key_first($counts);
    }

    /**
     * Numărul de telefon: cel formatat sau „+373 69067879” din prefix și număr.
     */
    private function phoneNumber(DOMNode $node): string
    {
        $formatted = $this->value('FormattedNumber', $node);
        if ($formatted !== '') {
            return $formatted;
        }

        $number = $this->value('DialNumber', $node);
        $dialing = ltrim($this->value('CountryDialing', $node), '+');

        return $number === '' ? '' : ($dialing !== '' ? '+'.$dialing.' '.$number : $number);
    }

    private function isHttpUrl(string $value): bool
    {
        return (bool) preg_match('#^https?://#i', $value);
    }

    /**
     * Limba maternă din text liber („Romana”, „Română”, „Romanian”), în limba CV-ului.
     */
    private function nativeLanguageName(string $value, string $locale): string
    {
        if (preg_match('/^(?:ro|rom|rum|romana|română|romanian)/iu', trim($value))) {
            return $this->languageFromCode('ro', $locale);
        }

        return mb_convert_case(trim($value), MB_CASE_TITLE);
    }

    /**
     * Textul unui câmp Europass care e HTML (ex. „&lt;ol&gt;&lt;li&gt;…”, cum îl scrie editorul Europass):
     * un rând pe paragraf sau punct, punctele cu „• ”. Textul simplu rămâne neschimbat.
     */
    private function htmlLines(string $value): string
    {
        $value = trim($value);

        if ($value === '' || ! preg_match('#<[a-z][^>]*>#i', $value)) {
            return $value;
        }

        $text = (string) preg_replace('#<li[^>]*>#i', "\n• ", $value);
        $text = (string) preg_replace('#<br\s*/?>|</(?:p|div|li|ol|ul|h[1-6])>#i', "\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $lines = [];
        foreach (explode("\n", $text) as $line) {
            $line = trim((string) preg_replace('/\s+/u', ' ', $line));
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Calea relativă „A/B/C” → XPath după local-name().
     */
    private function path(string $path): string
    {
        return implode('/', array_map(fn (string $part): string => "*[local-name()='{$part}']", explode('/', $path)));
    }

    private function first(string $path, ?DOMNode $context): ?DOMNode
    {
        if ($context === null) {
            return null;
        }

        $nodes = $this->xpath->query('.//'.$this->path($path), $context);
        $node = $nodes !== false ? $nodes->item(0) : null;

        return $node instanceof DOMNode ? $node : null;
    }

    /**
     * @return list<DOMNode>
     */
    private function all(string $path, ?DOMNode $context): array
    {
        if ($context === null) {
            return [];
        }

        $nodes = $this->xpath->query('./'.$this->path($path), $context);
        if ($nodes === false || $nodes->length === 0) {
            $nodes = $this->xpath->query('.//'.$this->path($path), $context);
        }

        $result = [];
        foreach ($nodes ?: [] as $node) {
            if ($node instanceof DOMNode) {
                $result[] = $node;
            }
        }

        return $result;
    }

    private function value(string $path, ?DOMNode $context): string
    {
        return trim($this->first($path, $context)->textContent ?? '');
    }

    /**
     * @param  list<string>  $parts
     */
    private function joinNonEmpty(array $parts, string $glue = ', '): string
    {
        return implode($glue, array_filter(array_map('trim', $parts), fn (string $part): bool => $part !== ''));
    }

    /**
     * @return list<string>
     */
    private function splitList(string $text): array
    {
        $parts = preg_split('/\s*(?:[,;•·|\n])\s*/u', $text) ?: [];

        return array_values(array_filter(array_map('trim', $parts), fn (string $part): bool => $part !== '' && mb_strlen($part) <= 80));
    }
}
