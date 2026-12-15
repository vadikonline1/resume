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
     * Desenează fundalurile care trec de marginile textului (config „page_band” și „page_header”), la începutul
     * fiecărei pagini, sub conținut. „page_band” e pe toate paginile; „page_header” doar pe prima pagină.
     * Culoarea e cea fixată în config sau, lipsind, culoarea de accent aleasă de persoană.
     */
    private function drawPageBand(Dompdf $dompdf, ResumeViewModel $cv): void
    {
        $band = ResumeTemplates::pageBand($cv->template);
        $header = ResumeTemplates::pageHeader($cv->template);
        $callbacks = [];

        $bandColor = $band === null ? null : $this->rgb($band['color'] ?? $cv->accent);
        if ($band !== null && $bandColor !== null) {
            $width = (float) $band['width_mm'] * 72 / 25.4;

            $callbacks[] = [
                'event' => 'begin_page_render',
                'f' => function ($frame, Canvas $canvas) use ($band, $bandColor, $width): void {
                    $x = $band['side'] === 'right' ? $canvas->get_width() - $width : 0;
                    $canvas->filled_rectangle($x, 0, $width, $canvas->get_height(), $bandColor);
                },
            ];
        }

        $headerColor = $header === null ? null : $this->rgb($header['color'] ?? $cv->accent);
        if ($header !== null && $headerColor !== null) {
            $height = (float) $header['height_mm'] * 72 / 25.4;

            $callbacks[] = [
                'event' => 'begin_page_render',
                'f' => function ($frame, Canvas $canvas) use ($height, $headerColor): void {
                    if ($canvas->get_page_number() === 1) {
                        $canvas->filled_rectangle(0, 0, $canvas->get_width(), $height, $headerColor);
                    }
                },
            ];
        }

        if ($callbacks !== []) {
            $dompdf->setCallbacks($callbacks);
        }
    }

    /**
     * @return list<float>|null culoarea RGB (0–1) pentru un #hex, sau null dacă nu e un cod valid
     */
    private function rgb(?string $color): ?array
    {
        $hex = ltrim((string) $color, '#');

        if (strlen($hex) !== 6 || ! ctype_xdigit($hex)) {
            return null;
        }

        return array_map(fn (string $part) => hexdec($part) / 255, str_split($hex, 2));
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
