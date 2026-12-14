<?php

/*
| Șabloanele CV (docs/PLAN.md §5).
|
| Fiecare șablon are un folder în resources/views/templates/{cheie}/ cu:
|   show.blade.php – fragment HTML (editor, pagina publică), primește $cv (App\Resumes\ResumeViewModel)
|   pdf.blade.php  – documentul complet pentru export PDF (dompdf)
| și o miniatură în public/images/templates/{cheie}.svg.
|
| Adăugarea unui șablon nou = un folder nou + o intrare aici (vezi CONTRIBUTING).
| „colors”: culorile de accent permise (prima e implicită); listă goală = șablon fără culoare.
| „page_band” (opțional): bandă în culoarea de accent desenată pe fiecare pagină a PDF-ului, sub conținut
|   (dompdf nu repetă fundalurile coloanelor pe paginile următoare): side = left|right, width_mm.
| Fonturile trebuie să aibă diacritice românești și chirilice: în PDF DejaVu Sans/Serif
| (incluse în dompdf), pe web Noto Sans/Serif (@fontsource, cu rezervă DejaVu).
*/

return [

    'default' => 'europass',

    'templates' => [
        'europass' => [
            'name' => 'Europass',
            'description' => 'The Europass structure and section order, sober, personal data in two columns.',
            'preview' => 'images/templates/europass.svg',
            'colors' => [],
        ],
        'classic' => [
            'name' => 'Classic',
            'description' => 'One column, serif typography, for traditional fields.',
            'preview' => 'images/templates/classic.svg',
            'colors' => [],
        ],
        'modern' => [
            'name' => 'Modern',
            'description' => 'Colored sidebar with contacts and skills, content on the right.',
            'preview' => 'images/templates/modern.svg',
            'colors' => ['#1e3a8a', '#0f766e', '#7c2d12', '#581c87', '#334155'],
            'page_band' => ['side' => 'left', 'width_mm' => 70],
        ],
        'minimal' => [
            'name' => 'Minimal',
            'description' => 'Lots of white space, no colors, easy to print and to read by ATS.',
            'preview' => 'images/templates/minimal.svg',
            'colors' => [],
        ],
        'creative' => [
            'name' => 'Creative',
            'description' => 'Header with photo, configurable accent color, compact to fit one page.',
            'preview' => 'images/templates/creative.svg',
            'colors' => ['#db2777', '#ea580c', '#0891b2', '#16a34a', '#4f46e5'],
        ],
    ],

];
