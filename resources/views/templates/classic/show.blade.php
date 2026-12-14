{{--
    Șablonul Classic: o coloană, tipografie serif, potrivit pentru domenii tradiționale.
    Primește $cv (App\Resumes\ResumeViewModel) și $pdf (true în exportul PDF).
--}}
@php($font = $pdf ? "'DejaVu Serif', serif" : "'Noto Serif', 'DejaVu Serif', Georgia, serif")
<div class="cv-root cv-classic" lang="{{ $cv->locale }}" data-template="classic">
    <style>
        @include('templates._partials.base-css', ['root' => '.cv-classic'])
        .cv-classic { font-family: {!! $font !!}; color: #111827; font-size: 10pt; @if (! $pdf) padding: 32pt 36pt; background: #fffefb; @endif }
        .cv-classic .cv-head { text-align: center; padding-bottom: 8pt; border-bottom: 1.5pt double #111827; }
        .cv-classic .cv-photo { width: 70pt; height: 84pt; margin: 0 auto 8pt auto; border: 0.5pt solid #9ca3af; }
        .cv-classic .cv-name { font-size: 22pt; font-weight: bold; letter-spacing: 1pt; line-height: 1.2; }
        .cv-classic .cv-headline { font-size: 11pt; font-style: italic; color: #374151; margin-top: 3pt; }
        .cv-classic .cv-contacts { margin-top: 6pt; font-size: 8.5pt; color: #374151; }
        .cv-classic .cv-contacts span { white-space: nowrap; }
        .cv-classic .cv-h { font-size: 10.5pt; font-weight: bold; text-transform: uppercase; letter-spacing: 1.5pt; text-align: center; border-bottom: 0.5pt solid #6b7280; padding-bottom: 2pt; margin-bottom: 7pt; }
        .cv-classic .cv-sub { font-style: italic; }
        .cv-classic .cv-url { color: #1f2937; text-decoration: underline; }
        .cv-classic .cv-tag { background: none; border: 0.5pt solid #9ca3af; }
        .cv-classic .cv-period { font-style: italic; }
        @if (! $pdf)
            @media (max-width: 640px) {
                .cv-classic { padding: 18pt 14pt; }
                .cv-classic .cv-row td { display: block; width: auto; text-align: left; padding-left: 0; }
            }
        @endif
    </style>

    <div class="cv-head">
        @if ($cv->photoSrc)
            <img class="cv-photo" src="{{ $cv->photoSrc }}" alt="">
        @endif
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
    </div>

    @foreach ($cv->sections as $section)
        @include('templates._partials.section', ['section' => $section, 'cv' => $cv, 'layout' => 'inline', 'languages' => 'grid'])
    @endforeach
</div>
