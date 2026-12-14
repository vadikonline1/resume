{{--
    Șablonul Europass: ordinea secțiunilor Europass, sobru, datele personale în două coloane.
    Primește $cv (App\Resumes\ResumeViewModel) și $pdf (true în exportul PDF).
--}}
@php($font = $pdf ? "'DejaVu Sans', sans-serif" : "'Noto Sans', 'DejaVu Sans', Arial, sans-serif")
<div class="cv-root cv-europass" lang="{{ $cv->locale }}" data-template="europass">
    <style>
        @include('templates._partials.base-css', ['root' => '.cv-europass'])
        .cv-europass { font-family: {!! $font !!}; @if (! $pdf) padding: 28pt 30pt; background: #fff; @endif }
        .cv-europass .cv-head { border-bottom: 2pt solid #0b3d91; }
        .cv-europass .cv-head td { padding-bottom: 10pt; }
        .cv-europass .cv-photo-cell { width: 92pt; padding-right: 14pt; }
        .cv-europass .cv-photo { width: 84pt; height: 100pt; border: 0.5pt solid #d1d5db; }
        .cv-europass .cv-name { font-size: 20pt; font-weight: bold; color: #0b3d91; line-height: 1.2; }
        .cv-europass .cv-headline { font-size: 11pt; color: #374151; margin-top: 2pt; }
        .cv-europass .cv-personal { margin-top: 8pt; }
        .cv-europass .cv-personal td { padding: 1.5pt 0; font-size: 8.5pt; }
        .cv-europass .cv-personal .cv-label { width: 15%; color: #6b7280; padding-right: 6pt; }
        .cv-europass .cv-personal .cv-value { width: 35%; padding-right: 8pt; word-wrap: break-word; }
        .cv-europass .cv-links { margin-top: 4pt; font-size: 8.5pt; color: #0b3d91; }
        .cv-europass .cv-links a { margin-right: 10pt; text-decoration: underline; }
        .cv-europass .cv-h { font-size: 10pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.6pt; color: #0b3d91; border-bottom: 0.75pt solid #9fb3d9; padding-bottom: 2pt; margin-bottom: 7pt; }
        .cv-europass .cv-period-col { width: 24%; color: #0b3d91; font-size: 8.5pt; padding-right: 10pt; }
        .cv-europass .cv-tag { background: #e8eef9; }
        .cv-europass .cv-langs-grid th { color: #0b3d91; }
        @if (! $pdf)
            @media (max-width: 640px) {
                .cv-europass { padding: 18pt 14pt; }
                .cv-europass .cv-personal td { display: block; width: auto; }
                .cv-europass .cv-personal .cv-label { padding-top: 4pt; }
                .cv-europass .cv-period-col { display: block; width: auto; padding-bottom: 2pt; }
                .cv-europass .cv-row .cv-main { display: block; }
            }
        @endif
    </style>

    <table class="cv-head">
        <tr>
            @if ($cv->photoSrc)
                <td class="cv-photo-cell"><img class="cv-photo" src="{{ $cv->photoSrc }}" alt=""></td>
            @endif
            <td>
                <h1 class="cv-name" data-test="preview-name">{{ $cv->name }}</h1>
                @if ($cv->headline)
                    <p class="cv-headline" data-test="preview-headline">{{ $cv->headline }}</p>
                @endif
                @if ($cv->contacts)
                    <table class="cv-personal">
                        @foreach (array_chunk($cv->contacts, 2) as $pair)
                            <tr>
                                @foreach ($pair as $contact)
                                    <td class="cv-label">{{ $contact['label'] }}</td>
                                    <td class="cv-value">@if ($contact['href'])<a href="{{ $contact['href'] }}">{{ $contact['value'] }}</a>@else{{ $contact['value'] }}@endif</td>
                                @endforeach
                                @if (count($pair) === 1)
                                    <td class="cv-label"></td><td class="cv-value"></td>
                                @endif
                            </tr>
                        @endforeach
                    </table>
                @endif
                @if ($cv->links)
                    <p class="cv-links">
                        @foreach ($cv->links as $link)
                            <a href="{{ $link['url'] }}" rel="noopener nofollow" target="_blank">{{ $link['label'] }}</a>
                        @endforeach
                    </p>
                @endif
            </td>
        </tr>
    </table>

    @foreach ($cv->sections as $section)
        @include('templates._partials.section', ['section' => $section, 'cv' => $cv, 'layout' => 'side', 'languages' => 'grid'])
    @endforeach
</div>
