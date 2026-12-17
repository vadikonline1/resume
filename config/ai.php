<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Agentul AI (docs/PLAN.md §13A)
    |--------------------------------------------------------------------------
    |
    | Fiecare utilizator își poate conecta propria cheie (Anthropic sau OpenAI).
    | Dacă nu are cheie, folosește agentul platformei, contra cost: contorizat
    | pe lună, cu plafon per utilizator. Fără procesator de plată: plafonul e
    | singurul control de cost.
    |
    */

    'timeout' => (int) env('AI_TIMEOUT', 60),

    // Cât text din CV ajunge la furnizor (caractere). Restul se taie.
    'max_cv_chars' => (int) env('AI_MAX_CV_CHARS', 20000),

    'platform' => [
        'provider' => env('AI_PLATFORM_PROVIDER', 'anthropic'),
        'key' => env('AI_PLATFORM_API_KEY'),
        'model' => env('AI_PLATFORM_MODEL') ?: 'claude-haiku-5-5',
        // Gol = adresa implicită a furnizorului. Setat de administrator (de ex. un gateway propriu).
        'base_url' => env('AI_PLATFORM_BASE_URL'),
        // Evaluări de candidaturi per utilizator și lună, din agentul platformei.
        'monthly_limit' => (int) env('AI_PLATFORM_MONTHLY_LIMIT', 50),
    ],

];
