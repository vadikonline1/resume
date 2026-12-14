<?php

namespace App\Imports\Parsers;

use App\Imports\DateParser;
use App\Imports\ImportException;
use App\Imports\LocaleDetector;
use ZipArchive;

/**
 * Citește arhiva „Get a copy of your data” de la LinkedIn și o transformă în draft.
 *
 * Siguranță: arhiva nu se dezarhivează pe disc. Se citesc în memorie doar CSV-urile cunoscute,
 * cu limită de mărime pe fișier, pe total și pe raportul de compresie (zip bomb).
 * Intrările cu „..”, căi absolute sau litere de disc sunt ignorate (path traversal).
 * Restul arhivei (mesaje, conexiuni etc.) nu se citește deloc.
 */
class LinkedInArchiveParser
{
    /**
     * Fișierele citite (numele în litere mici, fără spații/underscore) → cheia internă.
     */
    private const FILES = [
        'profile.csv' => 'profile',
        'positions.csv' => 'positions',
        'education.csv' => 'education',
        'skills.csv' => 'skills',
        'languages.csv' => 'languages',
        'certifications.csv' => 'certifications',
        'projects.csv' => 'projects',
        'courses.csv' => 'courses',
        'honors.csv' => 'honors',
        'volunteering.csv' => 'volunteering',
        'volunteeringexperiences.csv' => 'volunteering',
        'emailaddresses.csv' => 'emails',
        'phonenumbers.csv' => 'phones',
    ];

    /**
     * Antetele diferă între versiunile exportului: fiecare câmp are mai multe nume posibile (normalizate).
     */
    private const COLUMNS = [
        'first_name' => ['firstname'],
        'last_name' => ['lastname'],
        'headline' => ['headline'],
        'summary' => ['summary', 'about'],
        'address' => ['address'],
        'birth_date' => ['birthdate', 'dateofbirth'],
        'geo' => ['geolocation', 'location'],
        'websites' => ['websites', 'website'],
        'company' => ['companyname', 'company', 'organization', 'organizationname'],
        'title' => ['title', 'position', 'role', 'name'],
        'description' => ['description', 'notes', 'activities'],
        'location' => ['location'],
        'start' => ['startedon', 'startdate', 'from', 'issuedon', 'started'],
        'end' => ['finishedon', 'enddate', 'to', 'finished'],
        'school' => ['schoolname', 'school', 'institution'],
        'degree' => ['degreename', 'degree', 'fieldofstudy'],
        'name' => ['name', 'title', 'skill'],
        'proficiency' => ['proficiency', 'level'],
        'url' => ['url', 'link'],
        'authority' => ['authority', 'issuer', 'issuingorganization'],
        'number' => ['number', 'licensenumber'],
        'cause' => ['cause'],
        'email' => ['emailaddress', 'email'],
        'primary' => ['primary'],
        'phone' => ['number', 'phonenumber'],
    ];

    /** @var list<string> */
    private array $warnings = [];

    /**
     * @return array{draft: array<string, mixed>, text: string, warnings: list<string>}
     */
    public function parse(string $path): array
    {
        $files = $this->readCsvFiles($path);

        if ($files === []) {
            throw new ImportException(__('The archive does not contain LinkedIn profile files (Profile.csv, Positions.csv…). Upload the ZIP received from LinkedIn without changing it.'));
        }

        $rows = [];
        foreach ($files as $key => $content) {
            $rows[$key] = $this->csvRows($content);
        }

        $draft = [
            'personal' => $this->personal($rows),
            'sections' => array_values(array_filter([
                $this->summary($rows['profile'] ?? []),
                $this->experience($rows['positions'] ?? []),
                $this->education($rows['education'] ?? []),
                $this->languages($rows['languages'] ?? []),
                $this->simpleList('skills', $rows['skills'] ?? []),
                $this->certificates($rows['certifications'] ?? []),
                $this->projects($rows['projects'] ?? []),
                $this->volunteering($rows['volunteering'] ?? []),
                $this->courses($rows['courses'] ?? []),
                $this->honors($rows['honors'] ?? []),
            ])),
        ];

        $text = $this->summaryText($files);
        $draft['locale'] = LocaleDetector::detect($text);

        return ['draft' => $draft, 'text' => $text, 'warnings' => $this->warnings];
    }

    /**
     * @return array<string, string> cheia internă → conținutul CSV
     */
    private function readCsvFiles(string $path): array
    {
        $limits = config('resumes.import.zip');
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new ImportException(__('The file is not a valid ZIP archive.'));
        }

        try {
            if ($zip->numFiles > $limits['max_entries']) {
                throw new ImportException(__('The archive has too many files.'));
            }

            $files = [];
            $total = 0;

            for ($index = 0; $index < $zip->numFiles; $index++) {
                $stat = $zip->statIndex($index);
                if ($stat === false) {
                    continue;
                }

                $name = str_replace('\\', '/', $stat['name']);

                if ($this->isUnsafePath($name)) {
                    $this->warnings[] = __('Skipped an unsafe path in the archive: :name', ['name' => mb_substr($name, 0, 80)]);

                    continue;
                }

                $key = self::FILES[$this->normalizeFileName(basename($name))] ?? null;
                if ($key === null || isset($files[$key])) {
                    continue;
                }

                $size = (int) $stat['size'];
                $compressed = max(1, (int) $stat['comp_size']);

                if ($size > $limits['max_csv_bytes'] || $size / $compressed > $limits['max_ratio'] && $size > 1024 * 1024) {
                    throw new ImportException(__('The archive looks damaged or unsafe (a file is too large once unpacked).'));
                }

                $total += $size;
                if ($total > $limits['max_total_bytes']) {
                    throw new ImportException(__('The archive looks damaged or unsafe (a file is too large once unpacked).'));
                }

                $content = $this->readEntry($zip, $index, $limits['max_csv_bytes']);
                $files[$key] = $content;
            }

            return $files;
        } finally {
            $zip->close();
        }
    }

    /**
     * Citește o intrare în bucăți, oprindu-se la limită (dimensiunea declarată în ZIP poate minți).
     */
    private function readEntry(ZipArchive $zip, int $index, int $limit): string
    {
        $stream = $zip->getStreamIndex($index);
        if ($stream === false) {
            return '';
        }

        $content = '';
        while (! feof($stream)) {
            $chunk = fread($stream, 65536);
            if ($chunk === false) {
                break;
            }

            $content .= $chunk;
            if (strlen($content) > $limit) {
                fclose($stream);

                throw new ImportException(__('The archive looks damaged or unsafe (a file is too large once unpacked).'));
            }
        }
        fclose($stream);

        return $content;
    }

    private function isUnsafePath(string $name): bool
    {
        return str_starts_with($name, '/')
            || (bool) preg_match('#(^|/)\.\.(/|$)#', $name)
            || (bool) preg_match('/^[a-z]:/i', $name)
            || str_contains($name, "\0");
    }

    private function normalizeFileName(string $name): string
    {
        return strtolower(str_replace([' ', '_', '-'], '', $name));
    }

    /**
     * Rânduri CSV ca liste asociative cu antete normalizate. Sare peste preambulul „Notes:” din unele fișiere.
     *
     * @return list<array<string, string>>
     */
    private function csvRows(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? '';
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            return [];
        }
        fwrite($handle, $content);
        rewind($handle);

        $header = null;
        $rows = [];

        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            $row = array_map(fn ($cell): string => trim((string) $cell), $row);

            if ($header === null) {
                // Antetul e primul rând cu cel puțin o coloană cunoscută (preambulul „Notes:” e ignorat).
                $normalized = array_map(fn (string $cell): string => $this->normalizeHeader($cell), $row);
                if (count($row) > 1 || (! str_ends_with($row[0], ':') && $this->isKnownHeader($normalized[0]))) {
                    $header = $normalized;
                }

                continue;
            }

            if (count(array_filter($row, fn (string $cell): bool => $cell !== '')) === 0) {
                continue;
            }

            $assoc = [];
            foreach ($header as $position => $name) {
                $assoc[$name] = $row[$position] ?? '';
            }
            $rows[] = $assoc;
        }
        fclose($handle);

        return $rows;
    }

    private function normalizeHeader(string $header): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower($header)) ?? '';
    }

    private function isKnownHeader(string $header): bool
    {
        foreach (self::COLUMNS as $aliases) {
            if (in_array($header, $aliases, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, string>  $row
     */
    private function col(array $row, string $field): string
    {
        foreach (self::COLUMNS[$field] as $alias) {
            if (isset($row[$alias]) && $row[$alias] !== '') {
                return $row[$alias];
            }
        }

        return '';
    }

    /**
     * @param  array<string, list<array<string, string>>>  $rows
     * @return array<string, mixed>
     */
    private function personal(array $rows): array
    {
        $profile = $rows['profile'][0] ?? [];
        $geo = array_map('trim', explode(',', $this->col($profile, 'geo')));

        $email = '';
        foreach ($rows['emails'] ?? [] as $row) {
            $value = $this->col($row, 'email');
            if ($value !== '' && ($email === '' || strtolower($this->col($row, 'primary')) === 'yes')) {
                $email = $value;
            }
        }

        $phone = '';
        foreach ($rows['phones'] ?? [] as $row) {
            $phone = $phone ?: $this->col($row, 'phone');
        }

        $links = [];
        // „[PERSONAL:https://a.example,PORTFOLIO:https://b.example]” sau o listă simplă de URL-uri.
        if (preg_match_all('#(?:([A-Z_]+):)?(https?://[^\s,\]]+)#i', $this->col($profile, 'websites'), $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $links[] = ['label' => $match[1] !== '' ? ucfirst(strtolower($match[1])) : '', 'url' => $match[2]];
            }
        }

        return [
            'first_name' => $this->col($profile, 'first_name'),
            'last_name' => $this->col($profile, 'last_name'),
            'headline' => $this->col($profile, 'headline'),
            'address' => $this->col($profile, 'address'),
            'city' => count($geo) > 1 ? $geo[0] : '',
            'country' => count($geo) > 1 ? (string) end($geo) : $geo[0],
            'birth_date' => $this->birthDate($this->col($profile, 'birth_date')),
            'email' => $email,
            'phone' => $phone,
            'links' => $links,
        ];
    }

    private function birthDate(string $value): string
    {
        $timestamp = $value !== '' ? strtotime($value) : false;

        // Fără an (LinkedIn permite „Mar 14”), data nu e utilă într-un CV.
        return $timestamp !== false && preg_match('/\d{4}/', $value) ? date('Y-m-d', $timestamp) : '';
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @return array<string, mixed>|null
     */
    private function summary(array $rows): ?array
    {
        $text = $this->col($rows[0] ?? [], 'summary');

        return $text === '' ? null : ['type' => 'summary', 'items' => [['description' => $text]]];
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @return array<string, mixed>|null
     */
    private function experience(array $rows): ?array
    {
        $items = array_map(fn (array $row): array => [
            'title' => $this->col($row, 'title'),
            'subtitle' => $this->col($row, 'company'),
            'location' => $this->col($row, 'location'),
            'description' => $this->col($row, 'description'),
        ] + $this->dates($row), $rows);

        return $items === [] ? null : ['type' => 'experience', 'items' => $items];
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @return array<string, mixed>|null
     */
    private function education(array $rows): ?array
    {
        $items = array_map(fn (array $row): array => [
            'title' => $this->col($row, 'degree') ?: $this->col($row, 'school'),
            'subtitle' => $this->col($row, 'degree') !== '' ? $this->col($row, 'school') : '',
            'description' => trim($this->col($row, 'description')),
        ] + $this->dates($row, openEnded: false), $rows);

        return $items === [] ? null : ['type' => 'education', 'items' => $items];
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @return array<string, mixed>|null
     */
    private function languages(array $rows): ?array
    {
        $items = [];
        foreach ($rows as $row) {
            $level = LanguageLevels::fromText($this->col($row, 'proficiency'));
            $items[] = ['title' => $this->col($row, 'name'), 'cefr' => $level['cefr'], 'native' => $level['native']];
        }

        return $items === [] ? null : ['type' => 'languages', 'items' => $items];
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @return array<string, mixed>|null
     */
    private function simpleList(string $type, array $rows): ?array
    {
        $items = array_map(fn (array $row): array => ['title' => $this->col($row, 'name')], $rows);

        return $items === [] ? null : ['type' => $type, 'items' => $items];
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @return array<string, mixed>|null
     */
    private function certificates(array $rows): ?array
    {
        $items = array_map(fn (array $row): array => [
            'title' => $this->col($row, 'name'),
            'subtitle' => $this->col($row, 'authority'),
            'url' => $this->col($row, 'url'),
            'description' => $this->col($row, 'number') !== '' ? __('License number: :number', ['number' => $this->col($row, 'number')]) : '',
        ] + $this->dates($row, openEnded: false), $rows);

        return $items === [] ? null : ['type' => 'certificates', 'items' => $items];
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @return array<string, mixed>|null
     */
    private function projects(array $rows): ?array
    {
        $items = array_map(fn (array $row): array => [
            'title' => $this->col($row, 'title'),
            'url' => $this->col($row, 'url'),
            'description' => $this->col($row, 'description'),
        ] + $this->dates($row), $rows);

        return $items === [] ? null : ['type' => 'projects', 'items' => $items];
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @return array<string, mixed>|null
     */
    private function volunteering(array $rows): ?array
    {
        $items = array_map(fn (array $row): array => [
            'title' => $this->col($row, 'title'),
            'subtitle' => $this->col($row, 'company'),
            'description' => trim($this->col($row, 'description')."\n".($this->col($row, 'cause') !== '' ? __('Cause: :cause', ['cause' => $this->col($row, 'cause')]) : '')),
        ] + $this->dates($row), $rows);

        return $items === [] ? null : ['type' => 'volunteering', 'items' => $items];
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @return array<string, mixed>|null
     */
    private function courses(array $rows): ?array
    {
        $items = array_map(fn (array $row): array => [
            'title' => $this->col($row, 'name'),
            'subtitle' => $this->col($row, 'number'),
        ], $rows);

        return $items === [] ? null : ['type' => 'custom', 'title' => __('Courses'), 'items' => $items];
    }

    /**
     * @param  list<array<string, string>>  $rows
     * @return array<string, mixed>|null
     */
    private function honors(array $rows): ?array
    {
        $items = array_map(fn (array $row): array => [
            'title' => $this->col($row, 'title'),
            'description' => $this->col($row, 'description'),
            'start' => DateParser::parse($this->col($row, 'start')) ?? '',
        ], $rows);

        return $items === [] ? null : ['type' => 'custom', 'title' => __('Honors and awards'), 'items' => $items];
    }

    /**
     * Perioada unui rând. „Finished On” gol la o poziție înseamnă „în prezent”.
     *
     * @param  array<string, string>  $row
     * @return array{start: string, end: string, current: bool}
     */
    private function dates(array $row, bool $openEnded = true): array
    {
        $start = DateParser::parse($this->col($row, 'start')) ?? '';
        $endRaw = $this->col($row, 'end');
        $current = DateParser::isPresent($endRaw) || ($openEnded && $endRaw === '' && $start !== '');

        return ['start' => $start, 'end' => $current ? '' : (DateParser::parse($endRaw) ?? ''), 'current' => $current];
    }

    /**
     * Textul arătat în ecranul de verificare: doar fișierele citite, nu toată arhiva.
     *
     * @param  array<string, string>  $files
     */
    private function summaryText(array $files): string
    {
        $parts = [];
        foreach ($files as $key => $content) {
            $parts[] = '## '.$key."\n".trim(mb_substr($content, 0, 8000));
        }

        return implode("\n\n", $parts);
    }
}
