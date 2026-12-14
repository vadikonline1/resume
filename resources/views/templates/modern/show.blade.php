{{--
    Șablonul Modern: bară laterală colorată (fotografie, contacte, limbi, competențe), conținutul în dreapta.
    Culoarea de accent se alege din config/resume_templates.php.
    Primește $cv (App\Resumes\ResumeViewModel) și $pdf (true în exportul PDF).
--}}
@php
    $font = $pdf ? "'DejaVu Sans', sans-serif" : "'Noto Sans', 'DejaVu Sans', Arial, sans-serif";
    $accent = $cv->accent ?? '#1e3a8a';
@endphp
<div class="cv-root cv-modern" lang="{{ $cv->locale }}" data-template="modern">
    <style>
        @include('templates._partials.base-css', ['root' => '.cv-modern'])
        .cv-modern { font-family: {!! $font !!}; @if (! $pdf) background: #fff; @endif }
        .cv-modern .cv-layout { width: 100%; }
        .cv-modern .cv-side { width: 33%; background: {{ $accent }}; color: #fff; padding: 24pt 16pt; }
        .cv-modern .cv-content { padding: 24pt 22pt; }
        .cv-modern .cv-side-abs { position: absolute; left: 0; top: 0; width: 52mm; padding: 0; background: none; }
        .cv-modern .cv-content-flow { margin-left: 62mm; padding: 0; }
        .cv-modern .cv-photo { width: 96pt; height: 96pt; border-radius: 48pt; border: 2pt solid #fff; margin-bottom: 12pt; }
        .cv-modern .cv-side .cv-h { color: #fff; border-bottom: 0.75pt solid #fff; }
        .cv-modern .cv-side .cv-section { margin-top: 14pt; }
        .cv-modern .cv-side .cv-level, .cv-modern .cv-side .cv-sub, .cv-modern .cv-side .cv-desc, .cv-modern .cv-side .cv-tag-level, .cv-modern .cv-side .cv-lang-level { color: #fff; }
        .cv-modern .cv-side .cv-tag { background: none; border: 0.5pt solid #fff; color: #fff; }
        .cv-modern .cv-side .cv-entry { margin-bottom: 5pt; }
        .cv-modern .cv-contact { margin-bottom: 6pt; font-size: 8.5pt; word-wrap: break-word; }
        .cv-modern .cv-contact-label { font-size: 7pt; text-transform: uppercase; letter-spacing: 0.8pt; }
        .cv-modern .cv-side a { color: #fff; }
        .cv-modern .cv-name { font-size: 22pt; font-weight: bold; color: {{ $accent }}; line-height: 1.15; }
        .cv-modern .cv-headline { font-size: 11pt; color: #4b5563; margin-top: 3pt; }
        .cv-modern .cv-h { font-size: 10pt; font-weight: bold; text-transform: uppercase; letter-spacing: 1pt; color: {{ $accent }}; border-bottom: 1pt solid {{ $accent }}; padding-bottom: 2pt; margin-bottom: 7pt; }
        .cv-modern .cv-content .cv-section:first-of-type { margin-top: 16pt; }
        @if (! $pdf)
            @media (max-width: 640px) {
                .cv-modern .cv-layout > tbody > tr > td, .cv-modern .cv-layout > tr > td { display: block; width: auto; }
                .cv-modern .cv-row td { display: block; width: auto; text-align: left; padding-left: 0; }
            }
        @endif
    </style>

    @if ($pdf)
        {{-- dompdf nu împarte pe pagini un rând de tabel înalt: în PDF bara laterală e poziționată pe prima pagină,
             fundalul ei îl desenează ResumeRenderer pe fiecare pagină, iar conținutul curge normal în dreapta. --}}
        <div class="cv-side cv-side-abs">
            @include('templates.modern._side')
        </div>
        <div class="cv-content cv-content-flow">
            @include('templates.modern._main')
        </div>
    @else
        <table class="cv-layout">
            <tr>
                <td class="cv-side">
                    @include('templates.modern._side')
                </td>
                <td class="cv-content">
                    @include('templates.modern._main')
                </td>
            </tr>
        </table>
    @endif
</div>
