{{--
    Previzualizarea CV-ului pentru proprietar (date complete), în limba $locale.
    Câmpurile netraduse folosesc limba principală a CV-ului.
    Faza 4 înlocuiește acest fișier cu sistemul de șabloane (europass, classic, modern, minimal, creative).
--}}
@php
    $personal = $resume->personal;
    $headline = $personal ? ($personal->getTranslation('headline', $locale, false) ?: $personal->getTranslation('headline', $resume->default_locale, false)) : '';
    $contacts = $personal ? array_filter([
        $personal->email,
        $personal->phone,
        $personal->address,
        collect([$personal->city, $personal->country])->filter()->join(', '),
    ]) : [];
@endphp
<article class="flex flex-col gap-6 p-6 text-sm leading-relaxed" lang="{{ $locale }}">
    <header class="flex items-start gap-5 border-b border-zinc-200 pb-5">
        @if ($resume->photo_path)
            <img src="{{ route('resumes.photo', ['resume' => $resume, 'v' => substr(md5($resume->photo_path), 0, 8)]) }}" alt="" class="size-24 shrink-0 rounded-md object-cover">
        @endif
        <div class="min-w-0">
            <h2 class="text-2xl font-semibold text-zinc-900" data-test="preview-name">{{ $personal?->fullName() ?: __('Your name') }}</h2>
            @if ($headline)
                <p class="mt-1 text-base text-blue-700" data-test="preview-headline">{{ $headline }}</p>
            @endif
            @if ($contacts)
                <p class="mt-2 text-zinc-600">{{ implode(' · ', $contacts) }}</p>
            @endif
            @if ($personal?->nationality || $personal?->birth_date)
                <p class="text-zinc-600">
                    {{ collect([$personal->nationality ? __('Nationality').': '.$personal->nationality : null, $personal->birth_date ? __('Date of birth').': '.$personal->birth_date : null])->filter()->join(' · ') }}
                </p>
            @endif
            @if ($personal?->links)
                <p class="mt-1 flex flex-wrap gap-x-3">
                    @foreach ($personal->links as $link)
                        <a href="{{ $link['url'] }}" class="text-blue-700 underline" target="_blank" rel="noopener nofollow">{{ $link['label'] ?: parse_url($link['url'], PHP_URL_HOST) }}</a>
                    @endforeach
                </p>
            @endif
        </div>
    </header>

    @foreach ($resume->sections as $section)
        @continue(! $section->is_visible || $section->items->isEmpty())
        <section data-test="preview-section">
            <h3 class="mb-3 border-b-2 border-blue-700 pb-1 text-xs font-bold uppercase tracking-wider text-blue-800">{{ $section->displayTitle($locale) }}</h3>

            @if ($section->type === \App\Enums\ResumeSectionType::Languages)
                <table class="w-full text-start text-xs">
                    <thead>
                        <tr class="text-zinc-500">
                            <th class="py-1 text-start font-medium"></th>
                            @foreach (\App\Enums\LanguageLevel::skills() as $label)
                                <th class="px-1 py-1 text-center font-medium">{{ $label }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($section->items as $entry)
                            <tr class="border-t border-zinc-100">
                                <td class="py-1 font-medium text-zinc-900">{{ $entry->text('title', $locale) }}</td>
                                @if ($entry->metaValue('native'))
                                    <td colspan="5" class="px-1 py-1 text-center text-zinc-600">{{ __('Mother tongue') }}</td>
                                @else
                                    @foreach (array_keys(\App\Enums\LanguageLevel::skills()) as $skill)
                                        <td class="px-1 py-1 text-center">{{ $entry->metaValue('cefr')[$skill] ?? '–' }}</td>
                                    @endforeach
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @elseif (in_array($section->type, [\App\Enums\ResumeSectionType::DigitalSkills, \App\Enums\ResumeSectionType::DrivingLicence], true))
                <p class="flex flex-wrap gap-2">
                    @foreach ($section->items as $entry)
                        <span class="rounded bg-zinc-100 px-2 py-0.5 text-zinc-800">
                            {{ $entry->text('title', $locale) }}@if ($level = \App\Enums\SkillLevel::tryFrom((string) $entry->metaValue('level'))) · <span class="text-zinc-500">{{ $level->label() }}</span>@endif
                        </span>
                    @endforeach
                </p>
            @else
                <div class="flex flex-col gap-4">
                    @foreach ($section->items as $entry)
                        <div class="grid gap-1 sm:grid-cols-[8rem_minmax(0,1fr)] sm:gap-4">
                            <div class="text-xs text-zinc-500">{{ $entry->period() }}</div>
                            <div>
                                @if ($entry->text('title', $locale))
                                    <p class="font-semibold text-zinc-900">
                                        {{ $entry->text('title', $locale) }}
                                        @if ($level = \App\Enums\SkillLevel::tryFrom((string) $entry->metaValue('level')))
                                            <span class="font-normal text-zinc-500">· {{ $level->label() }}</span>
                                        @endif
                                    </p>
                                @endif
                                @if ($entry->text('subtitle', $locale) || $entry->text('location', $locale))
                                    <p class="text-zinc-700">{{ collect([$entry->text('subtitle', $locale), $entry->text('location', $locale)])->filter()->join(' · ') }}</p>
                                @endif
                                @if ($entry->metaValue('url'))
                                    <a href="{{ $entry->metaValue('url') }}" class="text-blue-700 underline" target="_blank" rel="noopener nofollow">{{ $entry->metaValue('url') }}</a>
                                @endif
                                @if ($entry->text('description', $locale))
                                    <p class="mt-1 whitespace-pre-line text-zinc-700">{{ $entry->text('description', $locale) }}</p>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    @endforeach
</article>
