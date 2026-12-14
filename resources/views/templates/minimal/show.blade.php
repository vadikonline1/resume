{{--
    Șablonul Minimal: mult spațiu alb, fără culori, ușor de printat și de citit de ATS
    (text liniar, fără grile sau coloane pentru conținut).
    Primește $cv (App\Resumes\ResumeViewModel) și $pdf (true în exportul PDF).
--}}
@php($font = $pdf ? "'DejaVu Sans', sans-serif" : "'Noto Sans', 'DejaVu Sans', Arial, sans-serif")
<div class="cv-root cv-minimal" lang="{{ $cv->locale }}" data-template="minimal">
    <style>
        @include('templates._partials.base-css', ['root' => '.cv-minimal'])
        .cv-minimal { font-family: {!! $font !!}; color: #111; font-size: 9.5pt; line-height: 1.5; @if (! $pdf) padding: 40pt 44pt; background: #fff; @endif }
        .cv-minimal .cv-name { font-size: 18pt; font-weight: normal; letter-spacing: 0.5pt; }
        .cv-minimal .cv-headline { font-size: 10.5pt; color: #444; margin-top: 2pt; }
        .cv-minimal .cv-contacts { margin-top: 8pt; color: #444; font-size: 8.5pt; }
        .cv-minimal .cv-section { margin-top: 20pt; }
        .cv-minimal .cv-h { font-size: 8.5pt; font-weight: bold; text-transform: uppercase; letter-spacing: 2pt; color: #111; margin-bottom: 8pt; }
        .cv-minimal .cv-entry { margin-bottom: 10pt; }
        .cv-minimal .cv-period, .cv-minimal .cv-level, .cv-minimal .cv-tag-level, .cv-minimal .cv-lang-level { color: #555; }
        .cv-minimal .cv-url { color: #111; }
        .cv-minimal .cv-sub, .cv-minimal .cv-desc { color: #333; }
        .cv-minimal .cv-tags { line-height: 1.5; }
        .cv-minimal .cv-tag { display: inline; background: none; padding: 0; margin: 0; }
        .cv-minimal .cv-tag:after { content: ","; }
        .cv-minimal .cv-tag:last-child:after { content: ""; }
        .cv-minimal .cv-langs { width: auto; }
        .cv-minimal .cv-langs .cv-lang-name { font-weight: normal; padding-right: 18pt; }
        .cv-minimal .cv-langs .cv-lang-level { text-align: left; }
        @if (! $pdf)
            @media (max-width: 640px) {
                .cv-minimal { padding: 20pt 14pt; }
                .cv-minimal .cv-row td { display: block; width: auto; text-align: left; padding-left: 0; }
            }
        @endif
    </style>

    <h1 class="cv-name" data-test="preview-name">{{ $cv->name }}</h1>
    @if ($cv->headline)
        <p class="cv-headline" data-test="preview-headline">{{ $cv->headline }}</p>
    @endif
    @if ($cv->contacts || $cv->links)
        <p class="cv-contacts">
            @foreach ($cv->contacts as $contact)
                {{ $contact['label'] }}: {{ $contact['value'] }}@if (! $loop->last || $cv->links) &nbsp;|&nbsp; @endif
            @endforeach
            @foreach ($cv->links as $link)
                <a href="{{ $link['url'] }}" rel="noopener nofollow" target="_blank">{{ $link['url'] }}</a>@if (! $loop->last) &nbsp;|&nbsp; @endif
            @endforeach
        </p>
    @endif

    @foreach ($cv->sections as $section)
        @include('templates._partials.section', ['section' => $section, 'cv' => $cv, 'layout' => 'inline', 'languages' => 'compact'])
    @endforeach
</div>
