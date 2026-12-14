{{--
    Corpul unei secțiuni, comun tuturor șabloanelor. Fiecare șablon stilizează clasele cv-* sub prefixul lui.
    Parametri: $section (din ResumeViewModel), $cv, $layout ('inline' | 'side' = perioada în coloana din stânga),
    $languages ('grid' = grila CEFR Europass | 'compact' = o linie pe limbă), $heading (opțional, implicit h2).
    Descrierile vin din editorul WYSIWYG, deja curățate de App\Support\RichText (description_html).
--}}
@php
    $layout ??= 'inline';
    $languages ??= 'grid';
@endphp
<section class="cv-section cv-section-{{ $section['type'] }}" data-test="preview-section">
    <h2 class="cv-h">{{ $section['title'] }}</h2>

    @if ($section['kind'] === 'text')
        @foreach ($section['items'] as $item)
            <div class="cv-desc cv-text cv-rich">{!! $item['description_html'] ?: e($item['title']) !!}</div>
        @endforeach
    @elseif ($section['kind'] === 'tags')
        <div class="cv-tags">
            @foreach ($section['items'] as $item)
                <span class="cv-tag">{{ $item['title'] }}@if ($item['level'])<span class="cv-tag-level"> · {{ $item['level'] }}</span>@endif</span>
            @endforeach
        </div>
    @elseif ($section['kind'] === 'languages')
        @php
            $natives = array_values(array_filter($section['items'], fn ($item) => $item['native']));
            $others = array_values(array_filter($section['items'], fn ($item) => ! $item['native']));
        @endphp
        @if ($natives)
            <p class="cv-lang-mother" data-test="mother-tongues">
                <span class="cv-lang-mother-label">{{ count($natives) > 1 ? __('Mother tongues') : __('Mother tongue') }}:</span>
                <strong>{{ implode(', ', array_map(fn ($item) => $item['title'], $natives)) }}</strong>
            </p>
        @endif
        @if ($others && $languages === 'grid')
            @if ($natives)
                <p class="cv-lang-other-label">{{ __('Other languages') }}:</p>
            @endif
            <table class="cv-langs-grid">
                <thead>
                    <tr>
                        <th rowspan="2"></th>
                        @foreach (\App\Enums\LanguageLevel::skillGroups() as $group)
                            <th class="cv-lang-group" colspan="{{ count($group['skills']) }}" @if (count($group['skills']) === 1) rowspan="2" @endif>{{ $group['label'] }}</th>
                        @endforeach
                    </tr>
                    <tr>
                        @foreach (\App\Enums\LanguageLevel::skillGroups() as $group)
                            @continue(count($group['skills']) === 1)
                            @foreach ($group['skills'] as $skill)
                                <th>{{ $cv->skillLabels[$skill] }}</th>
                            @endforeach
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($others as $item)
                        <tr>
                            <td class="cv-lang-name">{{ $item['title'] }}</td>
                            @foreach (array_keys($cv->skillLabels) as $skill)
                                <td>{{ $item['cefr'][$skill] ?? '–' }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="cv-lang-scale">{{ __('Levels: A1 and A2: basic user; B1 and B2: independent user; C1 and C2: proficient user.') }}</p>
        @elseif ($others)
            <table class="cv-langs">
                @foreach ($others as $item)
                    <tr>
                        <td class="cv-lang-name">{{ $item['title'] }}</td>
                        <td class="cv-lang-level">{{ $item['summary_level'] ?? '' }}</td>
                    </tr>
                @endforeach
            </table>
        @endif
    @else
        @foreach ($section['groups'] ?: array_map(fn ($item) => ['subtitle' => $item['subtitle'], 'location' => $item['location'], 'items' => [$item]], $section['items']) as $group)
            @php($grouped = count($group['items']) > 1)
            @if ($grouped)
                {{-- Aceeași organizație, mai multe poziții: organizația o singură dată. --}}
                <div class="cv-group" data-test="preview-group">
                    <div class="cv-group-head">
                        <span class="cv-group-name">{{ $group['subtitle'] }}</span>@if ($group['location'])<span class="cv-group-location"> · {{ $group['location'] }}</span>@endif
                    </div>
            @endif
            @foreach ($group['items'] as $item)
                @php($sub = $grouped ? ($group['location'] ? '' : $item['location']) : collect([$item['subtitle'], $item['location']])->filter()->join(' · '))
                <div @class(['cv-entry', 'cv-entry-grouped' => $grouped])>
                    @if ($layout === 'side')
                        <table class="cv-row">
                            <tr>
                                <td class="cv-period-col">{{ $item['period'] }}</td>
                                <td class="cv-main">
                                    @if ($item['title'])
                                        <div class="cv-title">{{ $item['title'] }}@if ($item['level'])<span class="cv-level"> · {{ $item['level'] }}</span>@endif</div>
                                    @endif
                                    @if ($sub)
                                        <div class="cv-sub">{{ $sub }}</div>
                                    @endif
                                    @if ($item['url'])
                                        <div class="cv-url"><a href="{{ $item['url'] }}" rel="noopener nofollow" target="_blank">{{ $item['url'] }}</a></div>
                                    @endif
                                    @if ($item['description_html'])
                                        <div class="cv-desc cv-rich">{!! $item['description_html'] !!}</div>
                                    @endif
                                </td>
                            </tr>
                        </table>
                    @else
                        <table class="cv-row">
                            <tr>
                                <td class="cv-main">
                                    <span class="cv-title">{{ $item['title'] }}</span>@if ($item['level'])<span class="cv-level"> · {{ $item['level'] }}</span>@endif
                                </td>
                                @if ($item['period'])
                                    <td class="cv-period">{{ $item['period'] }}</td>
                                @endif
                            </tr>
                        </table>
                        @if ($sub)
                            <div class="cv-sub">{{ $sub }}</div>
                        @endif
                        @if ($item['url'])
                            <div class="cv-url"><a href="{{ $item['url'] }}" rel="noopener nofollow" target="_blank">{{ $item['url'] }}</a></div>
                        @endif
                        @if ($item['description_html'])
                            <div class="cv-desc cv-rich">{!! $item['description_html'] !!}</div>
                        @endif
                    @endif
                </div>
            @endforeach
            @if ($grouped)
                </div>
            @endif
        @endforeach
    @endif
</section>
