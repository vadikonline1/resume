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
| „page_band” (opțional): bandă desenată pe fiecare pagină a PDF-ului, sub conținut
|   (dompdf nu repetă fundalurile coloanelor pe paginile următoare): side = left|right, width_mm, color (opțional, altfel accentul).
| „page_header” (opțional): antet colorat doar pe prima pagină, height_mm de la marginea de sus, color (opțional, altfel accentul).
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
        'navy' => [
            'name' => 'Navy',
            'description' => 'Navy header with the name centred and gold accents; grey sidebar with photo, education and language bars.',
            'preview' => 'images/templates/navy.svg',
            'colors' => ['#b08d57', '#0f766e', '#7c2d12'],
            'page_header' => ['height_mm' => 56, 'color' => '#1f2a44'],
            'page_band' => ['side' => 'left', 'width_mm' => 66, 'color' => '#ebe8e3'],
        ],
        'sand' => [
            'name' => 'Sand',
            'description' => 'Header with the photo and name, sand sidebar with contacts, education and skills.',
            'preview' => 'images/templates/sand.svg',
            'colors' => ['#3d4047', '#7c4a2d', '#2f5d62'],
            'page_header' => ['height_mm' => 52],
            'page_band' => ['side' => 'left', 'width_mm' => 68, 'color' => '#efe9e2'],
        ],
        'violet' => [
            'name' => 'Violet',
            'description' => 'Colored header with the photo and contacts as chips, one column with skill chips.',
            'preview' => 'images/templates/violet.svg',
            'colors' => ['#6d28d9', '#1d4ed8', '#be185d', '#0e7490'],
            'page_header' => ['height_mm' => 62],
        ],
        'slate' => [
            'name' => 'Slate',
            'description' => 'Colored header, light sidebar with contacts and language bars, achievements as bullet points.',
            'preview' => 'images/templates/slate.svg',
            'colors' => ['#334155', '#0f766e', '#7c2d12'],
            'page_header' => ['height_mm' => 46],
            'page_band' => ['side' => 'left', 'width_mm' => 64, 'color' => '#e9ecef'],
        ],
    ],

];
