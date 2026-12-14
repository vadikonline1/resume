<?php

return [

    /*
    | Câte zile rămâne publicat un anunț după publicare sau reactivare (docs/PLAN.md §10).
    | După termen, comanda `jobs:expire` (programată zilnic/orar) îl trece în „închis”.
    */
    'expiry_days' => (int) env('JOBS_EXPIRY_DAYS', 30),

    /*
    | Anunțurile pe pagina publică, pe pagină.
    */
    'per_page' => 12,

    /*
    | Monedele permise pentru salariu (cod ISO 4217).
    */
    'currencies' => ['MDL', 'RON', 'EUR', 'USD', 'RUB'],

];
