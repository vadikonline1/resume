<?php

/*
|--------------------------------------------------------------------------
| Protecție anti-robot: reCAPTCHA sau Cloudflare Turnstile
|--------------------------------------------------------------------------
|
| Opțională. Fără chei, protecția e dezactivată și formularele funcționează ca până acum.
| Un provider e activ doar dacă are AMBELE chei (cheia de site și secretul). Dacă ambii
| provideri sunt completați, CAPTCHA_PROVIDER alege; implicit e turnstile.
|
| Formularele protejate sunt listate în 'routes' (numele rutei => grupul de erori).
| Verificarea se face pe server; dacă serviciul nu răspunde la timp, cererea e refuzată.
|
*/

return [

    'provider' => env('CAPTCHA_PROVIDER') ?: null,

    // Secunde până la răspunsul serviciului de verificare (fail-closed la depășire).
    'timeout' => (int) env('CAPTCHA_TIMEOUT', 5),

    'providers' => [
        'turnstile' => [
            'site_key' => env('TURNSTILE_SITE_KEY') ?: null,
            'secret' => env('TURNSTILE_SECRET') ?: null,
            'script_url' => 'https://challenges.cloudflare.com/turnstile/v0/api.js',
            'verify_url' => 'https://challenges.cloudflare.com/turnstile/v0/siteverify',
            'field' => 'cf-turnstile-response',
            'origins' => ['https://challenges.cloudflare.com'],
        ],
        'recaptcha' => [
            'site_key' => env('RECAPTCHA_SITE_KEY') ?: null,
            'secret' => env('RECAPTCHA_SECRET') ?: null,
            'script_url' => 'https://www.google.com/recaptcha/api.js',
            'verify_url' => 'https://www.google.com/recaptcha/api/siteverify',
            'field' => 'g-recaptcha-response',
            'origins' => ['https://www.google.com', 'https://www.gstatic.com'],
        ],
    ],

    // Numele rutei => grupul de erori în care apare mesajul („default” sau „contact”).
    'routes' => [
        'login.store' => 'default',
        'register.store' => 'default',
        'password.email' => 'default',
        'resumes.public.contact' => 'contact',
        'recruiters.message' => 'recruiter-message',
    ],

];
