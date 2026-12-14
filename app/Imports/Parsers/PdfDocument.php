<?php

namespace App\Imports\Parsers;

use App\Imports\ImportException;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Smalot\PdfParser\PDFObject;
use Throwable;

/**
 * Textul și fișierele atașate ale unui PDF, citite cu smalot/pdfparser (PHP pur, merge și pe shared hosting).
 */
class PdfDocument
{
    /**
     * @param  list<string>  $attachments  conținutul fișierelor atașate (ex. XML-ul Europass)
     */
    private function __construct(
        public readonly string $text,
        public readonly int $pages,
        public readonly array $attachments,
    ) {}

    public static function fromFile(string $path, int $maxPages): self
    {
        $bytes = (string) file_get_contents($path);

        if (! str_starts_with(ltrim(substr($bytes, 0, 1024)), '%PDF-')) {
            throw new ImportException(__('The file is not a valid PDF.'));
        }

        $config = new Config;
        $config->setRetainImageContent(false);
        $config->setDecodeMemoryLimit(32 * 1024 * 1024);

        try {
            $pdf = (new Parser([], $config))->parseContent($bytes);
            $pages = $pdf->getPages();
        } catch (Throwable $e) {
            report($e);

            throw new ImportException(__('The PDF could not be read. It may be damaged or password-protected.'));
        }

        if (count($pages) > $maxPages) {
            throw new ImportException(__('The PDF has :count pages; the limit is :max.', ['count' => count($pages), 'max' => $maxPages]));
        }

        $text = [];
        foreach ($pages as $page) {
            try {
                $text[] = $page->getText();
            } catch (Throwable) {
                // O pagină nelizibilă nu oprește tot importul.
            }
        }

        $attachments = [];
        foreach ($pdf->getObjectsByType('EmbeddedFile') as $object) {
            if ($object instanceof PDFObject) {
                $content = $object->getContent();
                if ($content !== '' && strlen($content) <= 2 * 1024 * 1024) {
                    $attachments[] = $content;
                }
            }
        }

        return new self(self::cleanText(implode("\n", $text)), count($pages), $attachments);
    }

    /**
     * Rânduri curate: fără spații multiple, fără marcajele de pagină „Page 1 of 2”.
     */
    public static function cleanText(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\u{00A0}", "\f"], ["\n", "\n", ' ', "\n"], $text);
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
        }

        $lines = [];
        foreach (explode("\n", $text) as $line) {
            $line = trim(preg_replace('/[ \t]+/u', ' ', $line) ?? '');

            if (preg_match('/^(?:page|pagina|страница|стр\.)\s*\d+\s*(?:of|din|из|\/)\s*\d+$/iu', $line)) {
                continue;
            }

            $lines[] = $line;
        }

        return trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $lines)) ?? '');
    }

    public function hasText(): bool
    {
        return mb_strlen(preg_replace('/\s+/u', '', $this->text) ?? '') >= 30;
    }
}
