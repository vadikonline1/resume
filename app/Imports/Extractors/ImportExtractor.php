<?php

namespace App\Imports\Extractors;

use App\Enums\ResumeImportSource;

/**
 * Transformă textul unui CV (extras din PDF) într-un draft de import (vezi App\Imports\ImportDraft).
 */
interface ImportExtractor
{
    /**
     * Numele salvat în resume_imports.extractor: „heuristic” sau „ai”.
     */
    public function name(): string;

    /**
     * @return array<string, mixed> draftul brut (se normalizează după)
     */
    public function extract(string $text, ResumeImportSource $source): array;
}
