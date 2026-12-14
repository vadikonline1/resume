@props(['resume', 'link' => false])

{{-- Limbile CV-ului cu procentul de traducere (docs/PLAN.md §7), ex. „RO” „EN 80%”. --}}
@php($completion = \App\Resumes\ResumeTranslations::completion($resume))
@foreach ($completion as $code => $percent)
    @php($isMain = $code === $resume->default_locale)
    @php($label = strtoupper($code).($isMain ? '' : ' '.$percent.'%'))
    @php($title = $isMain ? __('Main language') : __(':language: :percent% translated', ['language' => \App\Enums\Locale::from($code)->nativeName(), 'percent' => $percent]))
    @if ($link && ! $isMain)
        <a href="{{ route('resumes.translate', ['resume' => $resume, 'lang' => $code]) }}" wire:navigate title="{{ $title }}" data-test="locale-completion" data-locale="{{ $code }}" data-percent="{{ $percent }}">
            <flux:badge size="sm" :color="$percent === 100 ? 'green' : 'amber'">{{ $label }}</flux:badge>
        </a>
    @else
        <flux:badge size="sm" :color="$isMain ? 'blue' : ($percent === 100 ? 'green' : 'amber')" title="{{ $title }}" data-test="locale-completion" data-locale="{{ $code }}" data-percent="{{ $percent }}">{{ $label }}</flux:badge>
    @endif
@endforeach
