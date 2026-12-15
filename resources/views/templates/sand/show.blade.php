{{--
    Șablonul Sand: antet închis cu fotografia și numele, bară bej cu datele de contact, studiile, competențele și limbile,
    coloana principală cu rezumatul și experiența. Culoarea de accent colorează antetul (gri-închis implicit).
    Primește $cv (App\Resumes\ResumeViewModel) și $pdf (true în exportul PDF).
--}}
@php
    $font = $pdf ? "'DejaVu Sans', sans-serif" : "'Noto Sans', 'DejaVu Sans', Arial, sans-serif";
    $accent = $cv->accent ?? '#3d4047';
    $sideTypes = ['education', 'languages', 'digital_skills', 'driving_licence'];
    $sideSections = array_values(array_filter($cv->sections, fn ($section) => in_array($section['type'], $sideTypes, true)));
    $mainSections = array_values(array_filter($cv->sections, fn ($section) => ! in_array($section['type'], $sideTypes, true)));
@endphp
<div class="cv-root cv-sand" lang="{{ $cv->locale }}" data-template="sand">
    <style>
        @include('templates._partials.base-css', ['root' => '.cv-sand'])
        .cv-sand { font-family: {!! $font !!}; @if (! $pdf) background: #fff; @endif }
        .cv-sand .cv-head { background: {{ $accent }}; color: #fff; @if ($pdf) height: 38mm; overflow: hidden; padding: 4mm 0 0 0; @else padding: 24pt 28pt; @endif }
        .cv-sand .cv-head-table td { vertical-align: middle; }
        .cv-sand .cv-photo-cell { width: 100pt; }
        .cv-sand .cv-photo { width: 88pt; height: 88pt; border-radius: 44pt; border: 3pt solid #fff; }
        .cv-sand .cv-name { font-size: 24pt; font-weight: bold; line-height: 1.15; color: #fff; }
        .cv-sand .cv-headline { font-size: 11pt; color: #e5e7eb; margin-top: 4pt; }
        .cv-sand .cv-head-line { margin-top: 10pt; font-size: 8.5pt; color: #e5e7eb; }
        .cv-sand .cv-side { width: 32%; background: #efe9e2; padding: 18pt 16pt; }
        .cv-sand .cv-main { padding: 18pt 0 18pt 22pt; }
        .cv-sand .cv-side-abs { position: absolute; left: 0; top: 52mm; width: 68mm; padding: 6mm 9mm 0 14mm; }
        .cv-sand .cv-main-flow { margin-left: 62mm; padding: 16pt 0 0 0; }
        .cv-sand .cv-h { font-size: 9.5pt; font-weight: bold; text-transform: uppercase; letter-spacing: 1.2pt; color: {{ $accent }}; border-bottom: 1pt solid {{ $accent }}; padding-bottom: 3pt; margin-bottom: 8pt; }
        .cv-sand .cv-side .cv-section { margin-top: 14pt; }
        .cv-sand .cv-main .cv-section { margin-top: 14pt; }
        .cv-sand .cv-contact { margin-bottom: 7pt; font-size: 8.5pt; word-wrap: break-word; }
        .cv-sand .cv-contact-label { font-size: 7pt; color: #6b7280; text-transform: uppercase; letter-spacing: 0.8pt; }
        .cv-sand .cv-side .cv-title { color: #1f2937; }
        .cv-sand .cv-side .cv-sub, .cv-sand .cv-side .cv-period { color: #6b7280; }
        .cv-sand .cv-main .cv-sub { color: #374151; font-style: italic; }
        .cv-sand .cv-main .cv-period { color: #6b7280; }
        .cv-sand .cv-tag { background: none; border: 0; padding: 0; margin: 0 0 2pt 0; display: block; color: #1f2937; }
        .cv-sand .cv-lang-name { color: #1f2937; }
        @if (! $pdf)
            @media (max-width: 640px) {
                .cv-sand .cv-layout > tbody > tr > td, .cv-sand .cv-layout > tr > td { display: block; width: auto; }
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
    </div>

    @if ($pdf)
        <div class="cv-side cv-side-abs">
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
