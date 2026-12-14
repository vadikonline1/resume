<?php

namespace App\Imports\Extractors;

use App\Enums\ResumeImportSource;
use App\Imports\Parsers\GenericTextParser;
use App\Imports\Parsers\LinkedInPdfParser;

/**
 * Parserul propriu al platformei: fără servicii externe, merge oriunde (inclusiv shared hosting).
 */
class HeuristicExtractor implements ImportExtractor
{
    public function name(): string
    {
        return 'heuristic';
    }

    public function extract(string $text, ResumeImportSource $source): array
    {
        return $source === ResumeImportSource::LinkedInPdf
            ? (new LinkedInPdfParser)->parse($text)
            : (new GenericTextParser)->parse($text);
    }
}
