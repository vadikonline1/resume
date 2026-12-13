<?php

/*
|--------------------------------------------------------------------------
| Contul de administrator global
|--------------------------------------------------------------------------
|
| Comanda `php artisan app:ensure-admin` creează acest cont dacă nu există
| (sau îi dă rolul de admin dacă emailul există deja). Parola se folosește
| doar la creare; după aceea se schimbă din interfață sau cu --reset-password.
|
*/

return [
    'name' => env('ADMIN_NAME', 'Administrator'),
    'email' => env('ADMIN_EMAIL'),
    'password' => env('ADMIN_PASSWORD'),
];
