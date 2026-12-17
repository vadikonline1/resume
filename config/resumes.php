<?php

return [

    /*
    | Câte CV-uri poate avea un candidat (CV-urile șterse nu se numără).
    */
    'max_per_user' => (int) env('CV_MAX_PER_USER', 10),

    /*
    | Fotografia din CV: dimensiunea maximă la încărcare (KB) și latura maximă după redimensionare (px).
    | Fotografia se recodează în JPEG, deci metadatele EXIF (inclusiv GPS) se pierd.
    */
    'photo' => [
        'max_upload_kb' => (int) env('CV_PHOTO_MAX_KB', 5120),
        'max_side' => 600,
        'quality' => 85,
    ],

    /*
    | Pagina publică (docs/PLAN.md §6): limitele pe IP pentru formularul „Contactează” și PDF-ul public.
    */
    'contact' => [
        'per_hour' => (int) env('CV_CONTACT_PER_HOUR', 5),
        'per_day' => (int) env('CV_CONTACT_PER_DAY', 20),
    ],

    'public_pdf_per_minute' => (int) env('CV_PUBLIC_PDF_PER_MINUTE', 20),

    /*
    | Trimiterea CV-ului pe email (docs/PLAN.md §8).
    | - daily_limit: câte adrese poate contacta o persoană în 24 de ore.
    | - max_recipients: câte adrese într-o singură trimitere.
    | - duplicate_hours: aceeași adresă nu primește de la aceeași persoană un CV în acest interval.
    | - utm_source_mode: ce ajunge în utm_source pe linkul din email: domain (implicit, ex. firma.md), token sau email.
    |   Adresa completă în URL ajunge în loguri și la analytics, de aceea implicitul e domeniul.
    */
    'send' => [
        'daily_limit' => (int) env('CV_SEND_DAILY_LIMIT', 20),
        'max_recipients' => 10,
        'duplicate_hours' => 24,
        'utm_source_mode' => env('CV_UTM_SOURCE_MODE', 'domain'),
        // După câte luni fără răspuns (sau în așteptare) trimiterea trece pe „fără răspuns”.
        'no_response_months' => (int) env('CV_SEND_NO_RESPONSE_MONTHS', 3),
    ],

    /*
    | Import din LinkedIn (arhiva ZIP) și PDF (docs/PLAN.md §10A).
    | Fișierul încărcat se șterge imediat după procesare; draftul expiră după `draft_ttl_hours`.
    */
    'import' => [
        'max_upload_kb' => (int) env('CV_IMPORT_MAX_KB', 10240),
        'max_pdf_pages' => (int) env('CV_IMPORT_MAX_PAGES', 10),
        'daily_limit' => (int) env('CV_IMPORT_DAILY_LIMIT', 10),
        'draft_ttl_hours' => 24,

        // Protecție la „zip bomb”: limite pe arhiva LinkedIn (doar CSV-urile cunoscute se citesc, în memorie).
        'zip' => [
            'max_entries' => 5000,
            'max_csv_bytes' => 5 * 1024 * 1024,
            'max_total_bytes' => 20 * 1024 * 1024,
            'max_ratio' => 200,
        ],

        /*
        | Extractor AI opțional: anthropic | openai | ollama. Gol = doar parserul propriu.
        | Dacă AI-ul nu e configurat, dă eroare sau depășește timpul, importul trece automat pe parserul propriu.
        */
        'ai' => [
            'driver' => env('CV_IMPORT_AI_DRIVER'),
            'timeout' => (int) env('CV_IMPORT_AI_TIMEOUT', 60),
            'max_chars' => 60000,
            // Doar pentru Anthropic: efort mic ajunge pentru extragere (mai rapid și mai ieftin). Gol = implicitul modelului.
            'effort' => env('CV_IMPORT_AI_EFFORT', 'low'),

            'anthropic' => [
                'key' => env('ANTHROPIC_API_KEY'),
                'model' => env('CV_IMPORT_AI_MODEL') ?: 'claude-opus-5-5',
                'url' => env('ANTHROPIC_BASE_URL') ?: 'https://api.anthropic.com',
            ],

            'openai' => [
                'key' => env('OPENAI_API_KEY'),
                'model' => env('CV_IMPORT_AI_MODEL') ?: 'gpt-5-mini',
                'url' => env('OPENAI_BASE_URL') ?: 'https://api.openai.com/v1',
            ],

            // Rulează local (fără terți), deci nu cere consimțământ pentru furnizor extern.
            'ollama' => [
                'model' => env('CV_IMPORT_AI_MODEL') ?: 'llama3.2',
                'url' => env('OLLAMA_URL') ?: 'http://localhost:11434',
            ],
        ],
    ],

    /*
    | Statisticile CV-ului (docs/PLAN.md §9 și §12). Fără cookie-uri și fără IP brut.
    | - dedupe_minutes: același vizitator (hash zilnic) pe același CV nu se numără din nou în acest interval.
    | - raw_retention_days: rândurile brute se șterg după atâtea zile (implicit 13 luni); agregatul zilnic rămâne.
    | - country_header: header opțional cu țara vizitatorului pus de proxy/CDN (ex. CF-IPCountry). Gol = fără țară.
    */
    'stats' => [
        'dedupe_minutes' => (int) env('CV_STATS_DEDUPE_MINUTES', 30),
        'raw_retention_days' => (int) env('CV_STATS_RAW_RETENTION_DAYS', 395),
        'country_header' => env('CV_STATS_COUNTRY_HEADER'),
    ],

];
