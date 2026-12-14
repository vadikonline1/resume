{{--
    Corpul unei secțiuni, comun tuturor șabloanelor. Fiecare șablon stilizează clasele cv-* sub prefixul lui.
    Parametri: $section (din ResumeViewModel), $cv, $layout ('inline' | 'side' = perioada în coloana din stânga),
    $languages ('grid' = grila CEFR Europass | 'compact' = o linie pe limbă), $heading (opțional, implicit h2).
--}}
@php
    $layout ??= 'inline';
    $languages ??= 'grid';
@endphp
<section class="cv-section cv-section-{{ $section['type'] }}" data-test="preview-section">
    <h2 class="cv-h">{{ $section['title'] }}</h2>

    @if ($section['kind'] === 'text')
        @foreach ($section['items'] as $item)
            <div class="cv-desc cv-text">{!! nl2br(e($item['description'] ?: $item['title'])) !!}</div>
        @endforeach
    @elseif ($section['kind'] === 'tags')
        <div class="cv-tags">
            @foreach ($section['items'] as $item)
                <span class="cv-tag">{{ $item['title'] }}@if ($item['level'])<span class="cv-tag-level"> · {{ $item['level'] }}</span>@endif</span>
            @endforeach
        </div>
    @elseif ($section['kind'] === 'languages' && $languages === 'grid')
        <table class="cv-langs-grid">
            <thead>
                <tr>
                    <th></th>
                    @foreach ($cv->skillLabels as $label)
                        <th>{{ $label }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($section['items'] as $item)
                    <tr>
                        <td class="cv-lang-name">{{ $item['title'] }}</td>
                        @if ($item['native'])
                            <td colspan="5" class="cv-lang-native">{{ $cv->motherTongueLabel }}</td>
                        @else
                            @foreach (array_keys($cv->skillLabels) as $skill)
                                <td>{{ $item['cefr'][$skill] ?? '–' }}</td>
                            @endforeach
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    @elseif ($section['kind'] === 'languages')
        <table class="cv-langs">
            @foreach ($section['items'] as $item)
                <tr>
                    <td class="cv-lang-name">{{ $item['title'] }}</td>
                    <td class="cv-lang-level">{{ $item['native'] ? $cv->motherTongueLabel : ($item['summary_level'] ?? '') }}</td>
                </tr>
            @endforeach
        </table>
    @else
        @foreach ($section['items'] as $item)
            @php($sub = collect([$item['subtitle'], $item['location']])->filter()->join(' · '))
            <div class="cv-entry">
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
                                @if ($item['description'])
                                    <div class="cv-desc">{!! nl2br(e($item['description'])) !!}</div>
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
                    @if ($item['description'])
                        <div class="cv-desc">{!! nl2br(e($item['description'])) !!}</div>
                    @endif
                @endif
            </div>
        @endforeach
    @endif
</section>
