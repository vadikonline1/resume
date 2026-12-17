<?php

use App\Http\Controllers\DataExportController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Route::livewire('settings/profile', 'pages::settings.profile')->name('profile.edit');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('settings/appearance', 'pages::settings.appearance')->name('appearance.edit');

    // Agentul AI: cheia proprie sau agentul platformei, cu consimțământ (docs/PLAN.md §13A).
    Route::livewire('settings/ai', 'pages::settings.ai')->name('ai.edit');

    // Datele mele (GDPR, docs/PLAN.md §12): export și ștergere cont.
    Route::livewire('settings/privacy', 'pages::settings.privacy')->name('privacy.edit');
    Route::get('settings/data-export', DataExportController::class)
        ->middleware('password.confirm')
        ->name('data-export.download');

    Route::livewire('settings/security', 'pages::settings.security')
        ->middleware([
            'password.confirm',
        ])
        ->name('security.edit');
});

Route::get('.well-known/passkey-endpoints', function () {
    return response()->json([
        'enroll' => route('security.edit'),
        'manage' => route('security.edit'),
    ]);
})->name('well-known.passkeys');
