{{--
    Șablonul Creative / Compact: antet colorat cu fotografie, accent configurabil, compact ca să încapă pe o pagină.
    Primește $cv (App\Resumes\ResumeViewModel) și $pdf (true în exportul PDF).
--}}
@php
    $font = $pdf ? "'DejaVu Sans', sans-serif" : "'Noto Sans', 'DejaVu Sans', Arial, sans-serif";
    $accent = $cv->accent ?? '#db2777';
@endphp
<div class="cv-root cv-creative" lang="{{ $cv->locale }}" data-template="creative">
    <style>
        @include('templates._partials.base-css', ['root' => '.cv-creative'])
        .cv-creative { font-family: {!! $font !!}; font-size: 8.5pt; line-height: 1.35; @if (! $pdf) background: #fff; @endif }
        .cv-creative .cv-band { background: {{ $accent }}; color: #fff; padding: {{ $pdf ? '10mm 10mm 8mm 10mm' : '20pt 22pt' }}; @if ($pdf) margin: -10mm -10mm 0 -10mm; @endif }
        .cv-creative .cv-photo-cell { width: 92pt; }
        .cv-creative .cv-photo { width: 80pt; height: 80pt; border-radius: 40pt; border: 2.5pt solid #fff; }
        .cv-creative .cv-initials { width: 80pt; height: 80pt; border-radius: 40pt; border: 2.5pt solid #fff; text-align: center; font-size: 26pt; font-weight: bold; line-height: 76pt; }
        .cv-creative .cv-name { font-size: 22pt; font-weight: bold; line-height: 1.15; color: #fff; }
        .cv-creative .cv-headline { font-size: 11pt; margin-top: 2pt; color: #fff; }
        .cv-creative .cv-contacts { margin-top: 7pt; font-size: 8pt; color: #fff; }
        .cv-creative .cv-contacts a { color: #fff; }
        .cv-creative .cv-contacts span { white-space: nowrap; }
        .cv-creative .cv-body { margin-top: 4pt; }
        .cv-creative .cv-main-col { width: 64%; padding: 0 14pt 18pt 22pt; }
        .cv-creative .cv-side-col { width: 36%; padding: 0 22pt 18pt 8pt; }
        .cv-creative .cv-body-flow { position: relative; }
        .cv-creative .cv-main-flow { width: auto; margin-right: 66mm; padding: 0; }
        .cv-creative .cv-side-abs { position: absolute; top: 0; right: 0; width: 60mm; padding: 0; }
        .cv-creative .cv-section { margin-top: 11pt; }
        .cv-creative .cv-entry { margin-bottom: 6pt; }
        .cv-creative .cv-h { font-size: 9.5pt; font-weight: bold; text-transform: uppercase; letter-spacing: 1pt; color: {{ $accent }}; margin-bottom: 5pt; }
        .cv-creative .cv-h:before { content: ""; display: inline-block; width: 12pt; height: 3pt; background: {{ $accent }}; margin-right: 5pt; vertical-align: middle; }
        .cv-creative .cv-tag { background: none; border: 0.75pt solid {{ $accent }}; color: #111827; }
        .cv-creative .cv-period { width: 34%; }
        @if (! $pdf)
            @media (max-width: 640px) {
                .cv-creative .cv-layout > tbody > tr > td, .cv-creative .cv-layout > tr > td { display: block; width: auto; padding: 0 14pt 10pt 14pt; }
                .cv-creative .cv-band td { display: block; width: auto; padding-bottom: 8pt; }
                .cv-creative .cv-row td { display: block; width: auto; text-align: left; padding-left: 0; }
            }
        @endif
    </style>

    <div class="cv-band">
        <table>
            <tr>
                <td class="cv-photo-cell">
                    @if ($cv->photoSrc)
                        <img class="cv-photo" src="{{ $cv->photoSrc }}" alt="">
                    @else
                        <div class="cv-initials">{{ $cv->initials() }}</div>
                    @endif
                </td>
                <td>
                    <h1 class="cv-name" data-test="preview-name">{{ $cv->name }}</h1>
                    @if ($cv->headline)
                        <p class="cv-headline" data-test="preview-headline">{{ $cv->headline }}</p>
                    @endif
                    @if ($cv->contacts || $cv->links)
                        <p class="cv-contacts">
                            @foreach ($cv->contacts as $contact)
                                <span>{{ in_array($contact['type'], ['nationality', 'birth_date', 'work_mode'], true) ? $contact['label'].': ' : '' }}@if ($contact['href'])<a href="{{ $contact['href'] }}">{{ $contact['value'] }}</a>@else{{ $contact['value'] }}@endif</span>@if (! $loop->last || $cv->links) &nbsp;·&nbsp; @endif
                            @endforeach
                            @foreach ($cv->links as $link)
                                <span><a href="{{ $link['url'] }}" rel="noopener nofollow" target="_blank">{{ $link['label'] }}</a></span>@if (! $loop->last) &nbsp;·&nbsp; @endif
                            @endforeach
                        </p>
                    @endif
                </td>
            </tr>
        </table>
    </div>

    @if ($pdf)
        {{-- dompdf nu împarte pe pagini un rând de tabel înalt: în PDF coloana din dreapta e poziționată
             lângă începutul conținutului, iar coloana principală curge normal pe pagini. --}}
        <div class="cv-body cv-body-flow">
            <div class="cv-side-col cv-side-abs">
                @foreach ($cv->sectionsFor('side') as $section)
                    @include('templates._partials.section', ['section' => $section, 'cv' => $cv, 'layout' => 'inline', 'languages' => 'compact'])
                @endforeach
            </div>
            <div class="cv-main-col cv-main-flow">
                @foreach ($cv->sectionsFor('main') as $section)
                    @include('templates._partials.section', ['section' => $section, 'cv' => $cv, 'layout' => 'inline', 'languages' => 'compact'])
                @endforeach
            </div>
        </div>
    @else
        <table class="cv-layout cv-body">
            <tr>
                <td class="cv-main-col">
                    @foreach ($cv->sectionsFor('main') as $section)
                        @include('templates._partials.section', ['section' => $section, 'cv' => $cv, 'layout' => 'inline', 'languages' => 'compact'])
                    @endforeach
                </td>
                <td class="cv-side-col">
                    @foreach ($cv->sectionsFor('side') as $section)
                        @include('templates._partials.section', ['section' => $section, 'cv' => $cv, 'layout' => 'inline', 'languages' => 'compact'])
                    @endforeach
                </td>
            </tr>
        </table>
    @endif
</div>
