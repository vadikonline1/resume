<?php

return [

    /*
    | Antetele de securitate trimise cu fiecare răspuns web (docs/PLAN.md §12). Content-Security-Policy
    | blochează scripturile și cadrele din alte surse. Dezactivează-l doar dacă integrezi un widget terț
    | pe care îl configurezi tu explicit.
    */
    'csp' => (bool) env('SECURITY_CSP', true),

    /*
    | Strict-Transport-Security: trimis doar pentru cereri HTTPS, cu durata din max_age (secunde).
    */
    'hsts' => (bool) env('SECURITY_HSTS', true),
    'hsts_max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 31536000),

];
