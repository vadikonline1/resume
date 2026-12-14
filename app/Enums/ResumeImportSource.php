<?php

namespace App\Enums;

/**
 * De unde vine un import de CV (docs/PLAN.md §10A).
 * La încărcare un PDF are sursa „pdf”; după analiză devine „linkedin_pdf” sau „europass_pdf” dacă e recunoscut.
 */
enum ResumeImportSource: string
{
    case LinkedInZip = 'linkedin_zip';
    case LinkedInPdf = 'linkedin_pdf';
    case EuropassPdf = 'europass_pdf';
    case Pdf = 'pdf';

    public function label(): string
    {
        return match ($this) {
            self::LinkedInZip => __('LinkedIn data archive'),
            self::LinkedInPdf => __('LinkedIn profile PDF'),
            self::EuropassPdf => __('Europass PDF'),
            self::Pdf => __('PDF'),
        };
    }
}
