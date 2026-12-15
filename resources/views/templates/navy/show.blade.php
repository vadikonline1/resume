{{--
    Șablonul Navy: antet bleumarin cu numele centrat și accente aurii; bară gri cu fotografie, studii și bare de limbi,
    coloana principală cu experiența. Culoarea aleasă e cea de accent (aur implicit).
    Primește $cv (App\Resumes\ResumeViewModel) și $pdf (true în exportul PDF).
--}}
@php
    $font = $pdf ? "'DejaVu Sans', sans-serif" : "'Noto Sans', 'DejaVu Sans', Arial, sans-serif";
    $accent = $cv->accent ?? '#b08d57';
    $sideSections = array_values(array_filter($cv->sections, fn ($section) => in_array($section['type'], ['education', 'languages', 'driving_licence'], true)));
    $mainSections = array_values(array_filter($cv->sections, fn ($section) => ! in_array($section['type'], ['education', 'languages', 'driving_licence'], true)));
    $initials = collect(preg_split('/\s+/u', trim($cv->name)) ?: [])->map(fn ($part) => mb_substr($part, 0, 1))->take(2)->join(' | ');
@endphp
<div class="cv-root cv-navy" lang="{{ $cv->locale }}" data-template="navy">
    <style>
        @include('templates._partials.base-css', ['root' => '.cv-navy'])
        .cv-navy { font-family: {!! $font !!}; @if (! $pdf) background: #fff; @endif }
        .cv-navy .cv-head { background: #1f2a44; color: #fff; text-align: center; @if ($pdf) height: 42mm; overflow: hidden; padding-top: 7mm; @else padding: 26pt 30pt 22pt; @endif }
        .cv-navy .cv-initials { color: {{ $accent }}; font-size: 11pt; letter-spacing: 3pt; }
        .cv-navy .cv-name { font-size: 22pt; font-weight: bold; letter-spacing: 3pt; text-transform: uppercase; margin-top: 4pt; line-height: 1.15; }
        .cv-navy .cv-headline { color: {{ $accent }}; font-size: 9pt; letter-spacing: 2pt; text-transform: uppercase; margin-top: 4pt; }
        .cv-navy .cv-contacts { margin-top: 12pt; }
        .cv-navy .cv-contacts td { text-align: center; font-size: 8.5pt; color: #fff; border-left: 0.6pt solid rgba(255,255,255,0.4); padding: 0 8pt; }
        .cv-navy .cv-contacts td:first-child { border-left: 0; }
        .cv-navy .cv-side { width: 30%; background: #ebe8e3; padding: 18pt 14pt 18pt 18pt; }
        .cv-navy .cv-main { padding: 18pt 22pt 18pt 22pt; }
        .cv-navy .cv-side-abs { position: absolute; left: 0; top: 56mm; width: 66mm; padding: 0 9mm 0 14mm; }
        .cv-navy .cv-main-flow { margin-left: 52mm; padding: 14pt 0 0 0; }
        .cv-navy .cv-photo { width: 92pt; height: 92pt; border-radius: 46pt; border: 3pt solid #fff; margin: 0 auto 12pt auto; }
        .cv-navy .cv-h { font-size: 10pt; font-weight: bold; text-transform: uppercase; letter-spacing: 2pt; color: #1f2a44; border-top: 0.8pt solid #1f2a44; border-bottom: 0.8pt solid #1f2a44; padding: 3pt 0; margin-bottom: 8pt; }
        .cv-navy .cv-side .cv-h { color: #1f2a44; }
        .cv-navy .cv-side .cv-section { margin-top: 16pt; }
        .cv-navy .cv-side .cv-title { color: #1f2a44; }
        .cv-navy .cv-side .cv-sub, .cv-navy .cv-side .cv-period { color: {{ $accent }}; }
        .cv-navy .cv-main .cv-section { margin-top: 16pt; }
        .cv-navy .cv-main .cv-title { color: #1f2a44; }
        .cv-navy .cv-main .cv-sub { color: {{ $accent }}; }
        .cv-navy .cv-main .cv-period { color: #6b7280; }
        .cv-navy .cv-bar-row { margin-bottom: 7pt; }
        .cv-navy .cv-bar-name { font-size: 8.5pt; font-weight: bold; color: #1f2a44; margin-bottom: 2pt; }
        .cv-navy .cv-bar-level { font-weight: normal; color: #6b7280; }
        .cv-navy .cv-bar { height: 4pt; }
        .cv-navy .cv-bar td { height: 4pt; padding: 0; font-size: 1pt; line-height: 1pt; }
        .cv-navy .cv-bar-fill { background: {{ $accent }}; }
        .cv-navy .cv-bar-rest { background: #cfcac2; }
        .cv-navy .cv-tag { background: none; color: #1f2a44; border-bottom: 0.6pt solid {{ $accent }}; border-radius: 0; padding: 0 4pt 0 0; margin-right: 6pt; }
        @if (! $pdf)
            @media (max-width: 640px) {
                .cv-navy .cv-layout > tbody > tr > td, .cv-navy .cv-layout > tr > td { display: block; width: auto; }
                .cv-navy .cv-contacts td { display: block; border-left: 0; }
            }
        @endif
    </style>

    <div class="cv-head">
        <div class="cv-initials">{{ $initials }}</div>
        <h1 class="cv-name" data-test="preview-name">{{ $cv->name }}</h1>
        @if ($cv->headline)
            <p class="cv-headline" data-test="preview-headline">{{ $cv->headline }}</p>
        @endif
        @if (array_slice($cv->contacts, 0, 3))
            <table class="cv-contacts">
                <tr>
                    @foreach (array_slice($cv->contacts, 0, 3) as $contact)
                        <td>{{ $contact['value'] }}</td>
                    @endforeach
                </tr>
            </table>
        @endif
    </div>

    @if ($pdf)
        {{-- Bara gri și fotografia sunt pe prima pagină; banda gri o desenează ResumeRenderer pe fiecare pagină. --}}
        <div class="cv-side cv-side-abs">
            @if ($cv->photoSrc)
                <img class="cv-photo" src="{{ $cv->photoSrc }}" alt="">
            @endif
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
