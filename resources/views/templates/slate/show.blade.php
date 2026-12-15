{{--
    Șablonul Slate: antet colorat cu numele centrat, bară gri-deschis cu fotografia, contactele și limbile,
    coloana principală cu obiectivul, competențele (listă) și realizările. Primește $cv și $pdf.
--}}
@php
    $font = $pdf ? "'DejaVu Sans', sans-serif" : "'Noto Sans', 'DejaVu Sans', Arial, sans-serif";
    $accent = $cv->accent ?? '#334155';
    $sideTypes = ['languages', 'driving_licence'];
    $sideSections = array_values(array_filter($cv->sections, fn ($section) => in_array($section['type'], $sideTypes, true)));
    $mainSections = array_values(array_filter($cv->sections, fn ($section) => ! in_array($section['type'], $sideTypes, true)));
@endphp
<div class="cv-root cv-slate" lang="{{ $cv->locale }}" data-template="slate">
    <style>
        @include('templates._partials.base-css', ['root' => '.cv-slate'])
        .cv-slate { font-family: {!! $font !!}; @if (! $pdf) background: #fff; @endif }
        .cv-slate .cv-head { background: {{ $accent }}; color: #fff; text-align: center; @if ($pdf) height: 32mm; overflow: hidden; padding: 6mm 0 0 0; @else padding: 22pt 28pt; @endif }
        .cv-slate .cv-name { font-size: 22pt; font-weight: bold; letter-spacing: 2pt; text-transform: uppercase; color: #fff; }
        .cv-slate .cv-pill { display: inline-block; margin-top: 8pt; border: 1pt solid #fff; border-radius: 10pt; padding: 2pt 12pt; font-size: 9pt; letter-spacing: 1pt; text-transform: uppercase; color: #fff; }
        .cv-slate .cv-side { width: 32%; background: #e9ecef; padding: 18pt 16pt; }
        .cv-slate .cv-main { padding: 18pt 0 0 22pt; }
        .cv-slate .cv-side-abs { position: absolute; left: 0; top: 46mm; width: 64mm; padding: 6mm 8mm 0 14mm; }
        .cv-slate .cv-main-flow { margin-left: 58mm; padding: 14pt 0 0 0; }
        .cv-slate .cv-photo { width: 88pt; height: 88pt; border-radius: 44pt; border: 3pt solid #fff; margin: 0 auto 10pt auto; }
        .cv-slate .cv-h { font-size: 9.5pt; font-weight: bold; text-transform: uppercase; letter-spacing: 1pt; color: {{ $accent }}; border-bottom: 1pt solid {{ $accent }}; padding-bottom: 3pt; margin-bottom: 8pt; }
        .cv-slate .cv-section { margin-top: 15pt; }
        .cv-slate .cv-contact { margin-bottom: 6pt; font-size: 8.5pt; word-wrap: break-word; }
        .cv-slate .cv-contact-label { font-size: 7pt; color: #6b7280; text-transform: uppercase; letter-spacing: 0.8pt; }
        .cv-slate .cv-bar-row { margin-bottom: 7pt; }
        .cv-slate .cv-bar-name { font-size: 8.5pt; font-weight: bold; color: #1f2937; margin-bottom: 2pt; }
        .cv-slate .cv-bar-level { font-weight: normal; color: #6b7280; }
        .cv-slate .cv-bar { height: 4pt; }
        .cv-slate .cv-bar td { height: 4pt; padding: 0; font-size: 1pt; line-height: 1pt; }
        .cv-slate .cv-bar-fill { background: {{ $accent }}; }
        .cv-slate .cv-bar-rest { background: #cbd2d9; }
        .cv-slate .cv-bullets { margin: 0; padding-left: 12pt; list-style-type: disc; }
        .cv-slate .cv-bullets li { margin-bottom: 2pt; }
        .cv-slate .cv-title { color: #1f2937; }
        .cv-slate .cv-period { color: #6b7280; }
        .cv-slate .cv-sub { color: {{ $accent }}; }
        .cv-slate .cv-tag { display: block; background: none; border: 0; padding: 0; margin: 0 0 2pt 0; color: #1f2937; }
        .cv-slate .cv-tag:before { content: "•  "; color: {{ $accent }}; }
        @if (! $pdf)
            @media (max-width: 640px) {
                .cv-slate .cv-layout > tbody > tr > td, .cv-slate .cv-layout > tr > td { display: block; width: auto; }
            }
        @endif
    </style>

    <div class="cv-head">
        <h1 class="cv-name" data-test="preview-name">{{ $cv->name }}</h1>
        @if ($cv->headline)
            <span class="cv-pill" data-test="preview-headline">{{ $cv->headline }}</span>
        @endif
    </div>

    @if ($pdf)
        <div class="cv-side cv-side-abs">
            @if ($cv->photoSrc)
                <img class="cv-photo" src="{{ $cv->photoSrc }}" alt="">
            @endif
            <h2 class="cv-h">{{ __('Contact details') }}</h2>
            @foreach ($cv->contacts as $contact)
                <div class="cv-contact">
                    <div class="cv-contact-label">{{ $contact['label'] }}</div>
                    <div>{{ $contact['value'] }}</div>
                </div>
            @endforeach
            @foreach ($cv->links as $link)
                <div class="cv-contact"><a href="{{ $link['url'] }}" rel="noopener nofollow" target="_blank">{{ $link['label'] }}</a></div>
            @endforeach
            @foreach ($sideSections as $section)
                @if ($section['type'] === 'languages')
                    <section class="cv-section">
                        <h2 class="cv-h">{{ $section['title'] }}</h2>
                        @include('templates._partials.bars', ['section' => $section])
                    </section>
                @else
                    @include('templates._partials.section', ['section' => $section, 'cv' => $cv, 'layout' => 'inline', 'languages' => 'compact'])
                @endif
            @endforeach
        </div>
        <div class="cv-main cv-main-flow">
            @foreach ($mainSections as $section)
                @include('templates._partials.section', ['section' => $section, 'cv' => $cv, 'layout' => 'inline', 'languages' => 'compact'])
            @endforeach
        </div>
    @else
        <table class="cv-layout">
            <tr>
                <td class="cv-side">
                    @if ($cv->photoSrc)
                        <img class="cv-photo" src="{{ $cv->photoSrc }}" alt="">
                    @endif
                    <h2 class="cv-h">{{ __('Contact details') }}</h2>
                    @foreach ($cv->contacts as $contact)
                        <div class="cv-contact">
                            <div class="cv-contact-label">{{ $contact['label'] }}</div>
                            <div>@if ($contact['href'])<a href="{{ $contact['href'] }}">{{ $contact['value'] }}</a>@else{{ $contact['value'] }}@endif</div>
                        </div>
                    @endforeach
                    @foreach ($cv->links as $link)
                        <div class="cv-contact"><a href="{{ $link['url'] }}" rel="noopener nofollow" target="_blank">{{ $link['label'] }}</a></div>
                    @endforeach
                    @foreach ($sideSections as $section)
                        @if ($section['type'] === 'languages')
                            <section class="cv-section">
                                <h2 class="cv-h">{{ $section['title'] }}</h2>
                                @include('templates._partials.bars', ['section' => $section])
                            </section>
                        @else
                            @include('templates._partials.section', ['section' => $section, 'cv' => $cv, 'layout' => 'inline', 'languages' => 'compact'])
                        @endif
                    @endforeach
                </td>
                <td class="cv-main">
                    @foreach ($mainSections as $section)
                        @include('templates._partials.section', ['section' => $section, 'cv' => $cv, 'layout' => 'inline', 'languages' => 'compact'])
                    @endforeach
                </td>
            </tr>
        </table>
    @endif
</div>
