{{-- Coloana principală a șablonului Modern (web și PDF). --}}
<h1 class="cv-name" data-test="preview-name">{{ $cv->name }}</h1>
@if ($cv->headline)
    <p class="cv-headline" data-test="preview-headline">{{ $cv->headline }}</p>
@endif

@foreach ($cv->sectionsFor('main') as $section)
    @include('templates._partials.section', ['section' => $section, 'cv' => $cv, 'layout' => 'inline', 'languages' => 'grid'])
@endforeach
