{{--
    Șablonul Violet: antet colorat (culoarea de accent) cu fotografia, numele și contactele ca etichete rotunde;
    corpul pe o coloană, cu perioadele în stânga și competențele ca etichete. Primește $cv și $pdf.
--}}
@php
    $font = $pdf ? "'DejaVu Sans', sans-serif" : "'Noto Sans', 'DejaVu Sans', Arial, sans-serif";
    $accent = $cv->accent ?? '#6d28d9';
@endphp
<div class="cv-root cv-violet" lang="{{ $cv->locale }}" data-template="violet">
    <style>
        @include('templates._partials.base-css', ['root' => '.cv-violet'])
        .cv-violet { font-family: {!! $font !!}; @if (! $pdf) background: #fff; @endif }
        .cv-violet .cv-head { background: {{ $accent }}; color: #fff; @if ($pdf) height: 48mm; overflow: hidden; padding: 6mm 0 0 0; @else padding: 24pt 28pt 22pt 28pt; @endif }
        .cv-violet .cv-head-table td { vertical-align: middle; }
        .cv-violet .cv-photo-cell { width: 96pt; }
        .cv-violet .cv-photo { width: 84pt; height: 84pt; border-radius: 42pt; border: 3pt solid #fff; }
        .cv-violet .cv-name { font-size: 24pt; font-weight: bold; line-height: 1.1; color: #fff; }
        .cv-violet .cv-headline { font-size: 11pt; color: #f5f3ff; margin-top: 4pt; }
        .cv-violet .cv-chips { margin-top: 12pt; line-height: 2; }
        .cv-violet .cv-chip { display: inline-block; background: #fff; color: {{ $accent }}; font-size: 8pt; padding: 1pt 8pt; border-radius: 9pt; margin: 0 5pt 4pt 0; }
        .cv-violet .cv-body { padding: 18pt 0 0 0; }
        .cv-violet .cv-h { font-size: 10pt; font-weight: bold; text-transform: uppercase; letter-spacing: 1pt; color: {{ $accent }}; margin-bottom: 7pt; padding-bottom: 2pt; border-bottom: 1.2pt solid {{ $accent }}; }
        .cv-violet .cv-section { margin-top: 15pt; }
        .cv-violet .cv-title { color: #1f2937; }
        .cv-violet .cv-period { color: {{ $accent }}; }
        .cv-violet .cv-tag { background: #ede9fe; color: #4c1d95; border-radius: 8pt; padding: 0 7pt; margin: 0 4pt 4pt 0; }
        .cv-violet .cv-lang-name { color: #1f2937; }
        .cv-violet .cv-lang-level { color: {{ $accent }}; }
        @if (! $pdf)
            @media (max-width: 640px) {
                .cv-violet .cv-row td { display: block; width: auto; text-align: left; padding-left: 0; }
                .cv-violet .cv-period-col { display: block; width: auto; }
            }
        @endif
    </style>

    <div class="cv-head">
        <table class="cv-head-table">
            <tr>
                @if ($cv->photoSrc)
                    <td class="cv-photo-cell"><img class="cv-photo" src="{{ $cv->photoSrc }}" alt=""></td>
                @endif
                <td>
                    <h1 class="cv-name" data-test="preview-name">{{ $cv->name }}</h1>
                    @if ($cv->headline)
                        <p class="cv-headline" data-test="preview-headline">{{ $cv->headline }}</p>
                    @endif
                </td>
            </tr>
        </table>
        @if ($cv->contacts || $cv->links)
            <p class="cv-chips">
                @foreach ($cv->contacts as $contact)
                    <span class="cv-chip">{{ $contact['value'] }}</span>
                @endforeach
                @foreach ($cv->links as $link)
                    <span class="cv-chip">{{ $link['label'] }}</span>
                @endforeach
            </p>
        @endif
    </div>

    <div class="cv-body">
        @foreach ($cv->sections as $section)
            @include('templates._partials.section', ['section' => $section, 'cv' => $cv, 'layout' => 'side', 'languages' => 'compact'])
        @endforeach
    </div>
</div>
