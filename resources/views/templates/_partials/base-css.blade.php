{{-- Stiluri comune, sub prefixul șablonului ($root, ex. .cv-europass). Doar CSS suportat și de dompdf. --}}
{{ $root }} { color: #1f2937; font-size: 9.5pt; line-height: 1.4; text-align: left; }
{{ $root }} * { box-sizing: border-box; }
{{ $root }} h1, {{ $root }} h2, {{ $root }} h3, {{ $root }} p { margin: 0; padding: 0; }
{{ $root }} table { border-collapse: collapse; width: 100%; }
{{ $root }} td, {{ $root }} th { padding: 0; vertical-align: top; text-align: left; }
{{ $root }} a { color: inherit; text-decoration: none; }
{{ $root }} .cv-section { margin-top: 14pt; }
{{ $root }} .cv-entry { margin-bottom: 8pt; page-break-inside: avoid; }
{{ $root }} .cv-title { font-weight: bold; }
{{ $root }} .cv-level { color: #6b7280; font-weight: normal; }
{{ $root }} .cv-period { width: 30%; text-align: right; color: #6b7280; font-size: 8.5pt; white-space: nowrap; padding-left: 8pt; }
{{ $root }} .cv-sub { color: #374151; }
{{ $root }} .cv-url { font-size: 8.5pt; color: #2563eb; word-wrap: break-word; }
{{ $root }} .cv-desc { margin-top: 2pt; color: #374151; }
{{ $root }} .cv-tags { line-height: 2; }
{{ $root }} .cv-tag { display: inline-block; padding: 0 5pt; margin: 0 3pt 3pt 0; background: #f3f4f6; border-radius: 3pt; line-height: 1.6; }
{{ $root }} .cv-tag-level { color: #6b7280; }
{{ $root }} .cv-langs td { padding: 1pt 0; }
{{ $root }} .cv-lang-name { font-weight: bold; }
{{ $root }} .cv-lang-level { text-align: right; color: #4b5563; }
{{ $root }} .cv-langs-grid th { font-size: 7.5pt; font-weight: normal; color: #6b7280; text-align: center; padding: 2pt 2pt; }
{{ $root }} .cv-langs-grid td { text-align: center; padding: 3pt 2pt; border-top: 0.5pt solid #e5e7eb; }
{{ $root }} .cv-langs-grid td.cv-lang-name { text-align: left; }
{{ $root }} .cv-langs-grid td.cv-lang-native { color: #4b5563; }
{{ $root }} .cv-photo { display: block; object-fit: cover; }
{{ $root }} .cv-rich p, {{ $root }} .cv-rich div { margin: 0; }
{{ $root }} .cv-rich ul, {{ $root }} .cv-rich ol { margin: 2pt 0 2pt 0; padding-left: 14pt; }
{{ $root }} .cv-rich ul { list-style-type: disc; }
{{ $root }} .cv-rich ol { list-style-type: decimal; }
{{ $root }} .cv-rich li { margin: 0 0 1pt 0; }
{{ $root }} .cv-rich h1, {{ $root }} .cv-rich h2, {{ $root }} .cv-rich h3 { font-size: 1em; font-weight: bold; margin: 3pt 0 1pt 0; }
{{ $root }} .cv-rich blockquote { margin: 2pt 0; padding-left: 8pt; border-left: 1.5pt solid #d1d5db; color: #4b5563; }
{{ $root }} .cv-rich pre { white-space: pre-wrap; font-family: inherit; margin: 2pt 0; }
{{ $root }} .cv-rich a { text-decoration: underline; color: #2563eb; }
{{ $root }} .cv-group { margin-bottom: 8pt; }
{{ $root }} .cv-group-head { font-weight: bold; margin-bottom: 3pt; }
{{ $root }} .cv-group-location { font-weight: normal; color: #6b7280; }
{{ $root }} .cv-entry-grouped { margin-bottom: 6pt; padding-left: 8pt; border-left: 1pt solid #e5e7eb; }
{{ $root }} .cv-lang-mother { margin-bottom: 4pt; }
{{ $root }} .cv-lang-mother-label, {{ $root }} .cv-lang-other-label { color: #4b5563; }
{{ $root }} .cv-lang-other-label { margin-bottom: 2pt; }
{{ $root }} .cv-langs-grid th.cv-lang-group { font-weight: bold; text-transform: uppercase; letter-spacing: 0.3pt; border-bottom: 0.5pt solid #e5e7eb; }
{{ $root }} .cv-lang-scale { margin-top: 3pt; font-size: 7pt; color: #9ca3af; }
