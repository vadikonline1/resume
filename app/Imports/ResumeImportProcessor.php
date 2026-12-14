<?php

namespace App\Imports;

use App\Enums\ResumeImportSource;
use App\Enums\ResumeImportStatus;
use App\Imports\Extractors\AiExtractor;
use App\Imports\Extractors\HeuristicExtractor;
use App\Imports\Parsers\EuropassXmlParser;
use App\Imports\Parsers\LinkedInArchiveParser;
use App\Imports\Parsers\LinkedInPdfParser;
use App\Imports\Parsers\PdfDocument;
use App\Models\ResumeImport;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Pipeline-ul de import (docs/PLAN.md §10A): citește fișierul, alege parserul, produce draftul de verificat.
 * Fișierul încărcat se șterge la final, indiferent de rezultat.
 */
class ResumeImportProcessor
{
    public function __construct(
        private readonly AiExtractor $ai,
        private readonly HeuristicExtractor $heuristic,
    ) {}

    public function process(ResumeImport $import): void
    {
        if (! $import->status->isPending()) {
            return;
        }

        $import->update(['status' => ResumeImportStatus::Processing]);

        try {
            $path = $import->file_path ? Storage::disk(ResumeImport::DISK)->path($import->file_path) : null;
            if ($path === null || ! is_file($path)) {
                throw new ImportException(__('The uploaded file is no longer available. Please upload it again.'));
            }

            $result = $import->source === ResumeImportSource::LinkedInZip
                ? $this->fromArchive($path)
                : $this->fromPdf($path, $import->use_ai);

            $draft = ImportDraft::normalize($result['draft']);

            if ($draft['sections'] === [] && $draft['personal']['first_name'] === '' && $draft['personal']['email'] === '') {
                throw new ImportException(__('No CV data was recognised in this file. Check that it is a CV, or fill in the CV manually.'));
            }

            $import->fill([
                'source' => $result['source'],
                'status' => ResumeImportStatus::Review,
                'extractor' => $result['extractor'],
                'detected_locale' => $draft['locale'],
                'extracted_text' => mb_substr($result['text'], 0, 100000),
                'draft' => $draft,
                'warnings' => array_values(array_unique($result['warnings'])),
                'error' => null,
            ]);
        } catch (ImportException $e) {
            $import->fill(['status' => ResumeImportStatus::Failed, 'error' => mb_substr($e->getMessage(), 0, 255)]);
        } catch (Throwable $e) {
            report($e);
            $import->fill(['status' => ResumeImportStatus::Failed, 'error' => __('The file could not be processed. Please try again or fill in the CV manually.')]);
        } finally {
            // GDPR: fișierul original nu se păstrează după procesare.
            $import->deleteFile();
            $import->save();
        }
    }

    /**
     * @return array{source: ResumeImportSource, extractor: string, draft: array<string, mixed>, text: string, warnings: list<string>}
     */
    private function fromArchive(string $path): array
    {
        $parsed = (new LinkedInArchiveParser)->parse($path);

        return [
            'source' => ResumeImportSource::LinkedInZip,
            'extractor' => $this->heuristic->name(),
            'draft' => $parsed['draft'],
            'text' => $parsed['text'],
            'warnings' => $parsed['warnings'],
        ];
    }

    /**
     * @return array{source: ResumeImportSource, extractor: string, draft: array<string, mixed>, text: string, warnings: list<string>}
     */
    private function fromPdf(string $path, bool $useAi): array
    {
        $pdf = PdfDocument::fromFile($path, (int) config('resumes.import.max_pdf_pages'));

        // 1) Europass cu XML atașat: import exact, fără AI.
        $xml = EuropassXmlParser::findXml($pdf->attachments);
        if ($xml !== null && ($draft = (new EuropassXmlParser)->parse($xml)) !== null) {
            return [
                'source' => ResumeImportSource::EuropassPdf,
                'extractor' => $this->heuristic->name(),
                'draft' => $draft,
                'text' => $pdf->text,
                'warnings' => [],
            ];
        }

        if (! $pdf->hasText()) {
            throw new ImportException(__('This PDF has no text (it looks scanned). Export the CV as a text PDF, or fill in the CV manually.'));
        }

        // 2) PDF LinkedIn sau 3) PDF generic: AI (dacă e configurat și persoana a acceptat), altfel parserul propriu.
        $source = LinkedInPdfParser::detect($pdf->text) ? ResumeImportSource::LinkedInPdf : ResumeImportSource::Pdf;
        $warnings = [];

        if ($useAi && AiExtractor::isConfigured()) {
            try {
                return [
                    'source' => $source,
                    'extractor' => $this->ai->name(),
                    'draft' => $this->ai->extract($pdf->text, $source),
                    'text' => $pdf->text,
                    'warnings' => [],
                ];
            } catch (Throwable $e) {
                Log::warning('CV import: AI extractor failed, using the built-in parser.', ['driver' => AiExtractor::driver(), 'error' => $e->getMessage()]);
                $warnings[] = __('The AI service did not respond, so the built-in parser was used. Check the proposed sections carefully.');
            }
        }

        return [
            'source' => $source,
            'extractor' => $this->heuristic->name(),
            'draft' => $this->heuristic->extract($pdf->text, $source),
            'text' => $pdf->text,
            'warnings' => $warnings,
        ];
    }
}
