{{--
    Bare de nivel pentru limbi (șabloanele cu bară laterală). Procentul vine din nivelul CEFR (ex. „B2” sau „B1–B2”),
    limba maternă e completă. Parametri: $section (secțiunea „languages”), $cv.
--}}
@php
    $levelPercent = ['A1' => 20, 'A2' => 35, 'B1' => 50, 'B2' => 65, 'C1' => 80, 'C2' => 95];
@endphp
@foreach ($section['items'] as $item)
    <div class="cv-bar-row">
        <div class="cv-bar-name">{{ $item['title'] }}@if ($item['native']) <span class="cv-bar-level">· {{ __('Mother tongue') }}</span>@elseif ($item['summary_level']) <span class="cv-bar-level">· {{ $item['summary_level'] }}</span>@endif</div>
        <table class="cv-bar">
            <tr>
                <td class="cv-bar-fill" style="width: {{ $item['native'] ? 100 : ($levelPercent[explode('–', (string) $item['summary_level'])[0]] ?? 50) }}%"></td>
                <td class="cv-bar-rest"></td>
            </tr>
        </table>
    </div>
@endforeach
