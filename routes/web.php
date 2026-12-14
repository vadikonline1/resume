<?php

use App\Enums\Locale;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\PublicResumeController;
use App\Http\Controllers\ResumePdfController;
use App\Http\Controllers\ResumePhotoController;
use App\Http\Controllers\TwoFactorCodeController;
use Illuminate\Support\Facades\Route;

$locales = implode('|', Locale::values());

// Pagini publice: fără prefix (limba detectată) și cu prefix /{locale}.
Route::view('/', 'home')->name('home');
Route::view('{locale}', 'home')->where('locale', $locales)->name('home.localized');

Route::get('locale/{lang}', LocaleController::class)
    ->where('lang', $locales)
    ->name('locale.switch');

// CV public (docs/PLAN.md §6): /{locale}/cv/{slug}, PDF, fotografie, formularul „Contactează”.
Route::controller(PublicResumeController::class)->group(function () use ($locales) {
    Route::get('cv/{slug}', 'redirect')->name('resumes.public.redirect');
    Route::get('cv/{slug}/photo', 'photo')->name('resumes.public.photo');
    Route::get('{locale}/cv/{slug}', 'show')->where('locale', $locales)->name('resumes.public');
    Route::get('{locale}/cv/{slug}/pdf', 'pdf')->where('locale', $locales)->middleware('throttle:resume-pdf')->name('resumes.public.pdf');
    Route::post('{locale}/cv/{slug}/contact', 'contact')->where('locale', $locales)->middleware('throttle:resume-contact')->name('resumes.public.contact');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');

    // CV-urile candidatului
    Route::middleware('role:person')->prefix('resumes')->group(function () {
        Route::livewire('/', 'pages::resumes.index')->name('resumes.index');
        Route::livewire('import', 'pages::resumes.import')->name('resumes.import');
        Route::livewire('import/{import}', 'pages::resumes.import-review')->name('resumes.import.show');
        Route::livewire('{resume}/edit', 'pages::resumes.edit')->name('resumes.edit');
        Route::livewire('{resume}/privacy', 'pages::resumes.privacy')->name('resumes.privacy');
        Route::livewire('{resume}/translate', 'pages::resumes.translate')->name('resumes.translate');
    });
    Route::get('resumes/{resume}/photo', ResumePhotoController::class)->name('resumes.photo');
    Route::get('resumes/{resume}/pdf', ResumePdfController::class)->name('resumes.pdf');

    // Zona companiei
    Route::middleware('role:company')->prefix('company')->group(function () {
        Route::livewire('/', 'pages::company.profile')->name('company.profile');
        Route::livewire('members', 'pages::company.members')->name('company.members');
    });

    // Administrare
    Route::middleware('can:admin')->prefix('admin')->group(function () {
        Route::livewire('/', 'pages::admin.index')->name('admin.index');
        Route::livewire('users', 'pages::admin.users')->name('admin.users');
        Route::livewire('companies', 'pages::admin.companies')->name('admin.companies');
        Route::livewire('companies/{company}', 'pages::admin.company')->name('admin.companies.show');
    });
});

// Invitație în companie: vizitatorul vede opțiunile de login/înregistrare.
Route::livewire('invitations/{token}', 'pages::invitations.show')->name('invitations.show');

// Pasul doi la login cu cod pe email sau Telegram (aplicația TOTP rămâne pe ruta Fortify).
Route::middleware(['guest', 'throttle:two-factor'])->prefix('two-factor-code')->group(function () {
    Route::post('send', [TwoFactorCodeController::class, 'send'])->name('two-factor.code.send');
    Route::post('verify', [TwoFactorCodeController::class, 'verify'])->name('two-factor.code.verify');
});

require __DIR__.'/settings.php';
