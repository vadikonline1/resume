<?php

namespace App\Resumes;

use App\Models\Resume;
use Barryvdh\DomPDF\Facade\Pdf;
use Closure;
use Dompdf\Canvas;
use Dompdf\Dompdf;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\Factory as ViewFactory;

/**
 * Randează un CV cu un șablon: fragment HTML (editor, pagina publică) sau PDF (dompdf).
 *
 * Etichetele (titlurile secțiunilor, „Limba maternă”, „prezent”...) se traduc în limba CV-ului,
 * nu în limba interfeței, așa că limba aplicației se schimbă doar pe durata randării.
 */
class ResumeRenderer
{
    public function __construct(private readonly ViewFactory $views) {}

    /**
     * @param  array<string, mixed>|null  $privacy  null = proprietarul (date complete)
     */
    public function viewModel(Resume $resume, string $locale, ?string $template = null, ?string $color = null, ?array $privacy = null): ResumeViewModel
    {
        return $this->inLocale($locale, fn () => ResumeViewModel::make($resume, $locale, $template, $color, $privacy));
    }

    /**
     * Fragmentul HTML al șablonului. $photoUrl = adresa fotografiei pe web (ruta proprietarului sau cea publică).
     */
    public function html(ResumeViewModel $cv, ?string $photoUrl = null): string
    {
        $cv->photoSrc = $cv->photoPath ? $photoUrl : null;

        return $this->inLocale($cv->locale, fn () => $this->template($cv, 'show', false)->render());
    }

    /**
     * Documentul PDF (octeții). Fotografia se pune inline (data URI): dompdf nu accesează rețeaua sau discul.
     */
    public function pdf(ResumeViewModel $cv): string
    {
        $cv->photoSrc = $cv->photoPath
            ? 'data:image/jpeg;base64,'.base64_encode((string) Storage::disk('local')->get($cv->photoPath))
            : null;

        return $this->inLocale($cv->locale, function () use ($cv): string {
            $html = $this->template($cv, 'pdf', true)->render();

            $pdf = Pdf::loadHTML($html)->setPaper('a4');
            $this->drawPageBand($pdf->getDomPDF(), $cv);

            return $pdf
                ->setOption([
                    'default_font' => 'DejaVu Sans',
                    'is_remote_enabled' => false,
                    'is_php_enabled' => false,
                    'is_javascript_enabled' => false,
                    'is_font_subsetting_enabled' => true,
                    'dpi' => 96,
                ])
                ->output();
        });
    }

    /**
     * Vederea șablonului (resources/views/templates/{cheie}/{show|pdf}.blade.php). Numele e dinamic
     * (șabloanele vin din config), de aceea se caută fișierul și se randează după cale.
     */
    private function template(ResumeViewModel $cv, string $type, bool $pdf): View
    {
        $path = $this->views->getFinder()->find("templates.{$cv->template}.{$type}");

        return $this->views->file($path, ['cv' => $cv, 'pdf' => $pdf]);
    }

    /**
     * Desenează banda de culoare a șablonului (config „page_band”) la începutul fiecărei pagini, sub conținut.
     */
    private function drawPageBand(Dompdf $dompdf, ResumeViewModel $cv): void
    {
        $band = ResumeTemplates::pageBand($cv->template);
        $hex = ltrim((string) $cv->accent, '#');

        if ($band === null || strlen($hex) !== 6) {
            return;
        }

        $color = array_map(fn (string $part) => hexdec($part) / 255, str_split($hex, 2));
        $width = (float) $band['width_mm'] * 72 / 25.4;

        $dompdf->setCallbacks([[
            'event' => 'begin_page_render',
            'f' => function ($frame, Canvas $canvas) use ($band, $color, $width): void {
                $x = $band['side'] === 'right' ? $canvas->get_width() - $width : 0;
                $canvas->filled_rectangle($x, 0, $width, $canvas->get_height(), $color);
            },
        ]]);
    }

    public function fileName(ResumeViewModel $cv): string
    {
        $base = Str::slug($cv->name) ?: 'cv';

        return "{$base}-cv-{$cv->locale}.pdf";
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function inLocale(string $locale, Closure $callback): mixed
    {
        $previous = App::getLocale();
        App::setLocale($locale);

        try {
            return $callback();
        } finally {
            App::setLocale($previous);
        }
    }
}
