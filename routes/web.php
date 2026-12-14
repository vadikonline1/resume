<?php

use App\Enums\Locale;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\PublicResumeController;
use App\Http\Controllers\ResumePdfController;
use App\Http\Controllers\ResumePhotoController;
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
    // Statisticile CV-urilor (docs/PLAN.md §9)
    Route::livewire('stats', 'pages::stats.index')->middleware('role:person')->name('stats');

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
        Route::livewire('notification-job', 'pages::admin.notifications')->name('admin.notifications');
        Route::livewire('notification-job/{log}', 'pages::admin.notification')->name('admin.notifications.show');
        Route::livewire('settings', 'pages::admin.settings')->name('admin.settings');
    });
});

// Invitație în companie: vizitatorul vede opțiunile de login/înregistrare.
Route::livewire('invitations/{token}', 'pages::invitations.show')->name('invitations.show');

require __DIR__.'/settings.php';
