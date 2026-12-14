{{-- Bara laterală a șablonului Modern (web și PDF). --}}
@if ($cv->photoSrc)
    <img class="cv-photo" src="{{ $cv->photoSrc }}" alt="">
@endif
@foreach ($cv->contacts as $contact)
    <div class="cv-contact">
        <div class="cv-contact-label">{{ $contact['label'] }}</div>
        <div>@if ($contact['href'])<a href="{{ $contact['href'] }}">{{ $contact['value'] }}</a>@else{{ $contact['value'] }}@endif</div>
    </div>
@endforeach
@foreach ($cv->links as $link)
    <div class="cv-contact"><a href="{{ $link['url'] }}" rel="noopener nofollow" target="_blank">{{ $link['label'] }}</a></div>
@endforeach

@foreach ($cv->sectionsFor('side') as $section)
    @include('templates._partials.section', ['section' => $section, 'cv' => $cv, 'layout' => 'inline', 'languages' => 'compact'])
@endforeach
