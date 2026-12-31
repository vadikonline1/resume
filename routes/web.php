<?php

use App\Enums\Locale;
use App\Http\Controllers\ApplicationResumeController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\JobApplicationController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\PublicJobController;
use App\Http\Controllers\PublicResumeController;
use App\Http\Controllers\RecruiterPageController;
use App\Http\Controllers\ResumePdfController;
use App\Http\Controllers\ResumePhotoController;
use App\Http\Controllers\ResumeSendController;
use App\Http\Controllers\TwoFactorCodeController;
use Illuminate\Support\Facades\Route;

$locales = implode('|', Locale::values());

// Pagini publice: fără prefix (limba detectată) și cu prefix /{locale}.
Route::get('/', HomeController::class)->name('home');
Route::get('{locale}', HomeController::class)->where('locale', $locales)->name('home.localized');

// Anunțuri companii (docs/PLAN.md §4, §10): lista și pagina fiecărui anunț publicat.
Route::get('jobs', [PublicJobController::class, 'redirect'])->name('jobs.redirect');
Route::get('jobs/{job}', [PublicJobController::class, 'redirectShow'])->whereNumber('job');
Route::get('{locale}/jobs', [PublicJobController::class, 'index'])->where('locale', $locales)->name('jobs.index');
Route::get('{locale}/jobs/{job}', [PublicJobController::class, 'show'])->where(['locale' => $locales, 'job' => '[0-9]+'])->name('jobs.show');

// Politica de confidențialitate și termenii (docs/PLAN.md §12), în fiecare limbă.
Route::get('{locale}/privacy', [LegalController::class, 'privacy'])->where('locale', $locales)->name('legal.privacy');
Route::get('{locale}/terms', [LegalController::class, 'terms'])->where('locale', $locales)->name('legal.terms');
Route::get('privacy', fn () => redirect()->route('legal.privacy', ['locale' => app()->getLocale()]));
Route::get('terms', fn () => redirect()->route('legal.terms', ['locale' => app()->getLocale()]));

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

// Pagina publică a recrutorului (insigna „Recrutor”): contacte și mesaj direct către recrutor.
Route::controller(RecruiterPageController::class)->group(function () use ($locales) {
    Route::get('{locale}/recruiters/{slug}', 'show')->where('locale', $locales)->name('recruiters.public');
    Route::post('{locale}/recruiters/{slug}/message', 'message')->where('locale', $locales)->middleware('throttle:recruiter-message')->name('recruiters.message');
});

// Linkurile din emailurile de trimitere (docs/PLAN.md §8): redirect cu utm_* și dezabonare semnată.
Route::get('t/{token}', [ResumeSendController::class, 'track'])->where('token', '[A-Za-z0-9]{64}')->name('resumes.send.track');
Route::middleware('signed')->controller(ResumeSendController::class)->group(function () {
    Route::get('unsubscribe/{token}', 'unsubscribeForm')->where('token', '[A-Za-z0-9]{64}')->name('resumes.send.unsubscribe');
    Route::post('unsubscribe/{token}', 'unsubscribe')->where('token', '[A-Za-z0-9]{64}')->name('resumes.send.unsubscribe.confirm');

    // Răspunsul companiei din email (acceptat, refuzat, în așteptare), cu confirmare prin POST.
    Route::get('respond/{token}/{decision}', 'respondForm')
        ->where(['token' => '[A-Za-z0-9]{64}', 'decision' => 'accepted|rejected|pending'])
        ->name('resumes.send.respond');
    Route::post('respond/{token}/{decision}', 'respond')
        ->where(['token' => '[A-Za-z0-9]{64}', 'decision' => 'accepted|rejected|pending'])
        ->name('resumes.send.respond.confirm');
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
        Route::livewire('{resume}/send', 'pages::resumes.send')->name('resumes.send');
    });
    // Candidaturile persoanei: trimitere, urmărire și retragere (docs/PLAN.md §14A)
    Route::middleware('role:person')->group(function () {
        Route::post('jobs/{job}/apply', [JobApplicationController::class, 'store'])
            ->whereNumber('job')
            ->middleware('throttle:20,1')
            ->name('jobs.apply');
        Route::livewire('applications', 'pages::applications.index')->name('applications.index');
    });

    // Conversațiile companie–candidat, aceeași pagină pentru ambele părți
    Route::middleware('role:person,company')->prefix('messages')->group(function () {
        Route::livewire('/', 'pages::messages.index')->name('messages.index');
        Route::livewire('{conversation}', 'pages::messages.index')->whereNumber('conversation')->name('messages.show');
    });

    // Zona recrutorului: pagina publică și inbox-ul mesajelor primite
    Route::middleware('role:recruiter')->prefix('recruiter')->group(function () {
        Route::livewire('profile', 'pages::recruiter.profile')->name('recruiter.profile');
        Route::livewire('messages', 'pages::recruiter.messages')->name('recruiter.messages');
    });

    // Statisticile CV-urilor (docs/PLAN.md §9)
    Route::livewire('stats', 'pages::stats.index')->middleware('role:person')->name('stats');

    Route::get('resumes/{resume}/photo', ResumePhotoController::class)->name('resumes.photo');
    Route::get('resumes/{resume}/pdf', ResumePdfController::class)->name('resumes.pdf');

    // Zona companiei
    Route::middleware('role:company')->prefix('company')->group(function () {
        Route::livewire('/', 'pages::company.profile')->name('company.profile');
        Route::livewire('members', 'pages::company.members')->name('company.members');
        Route::livewire('jobs', 'pages::company.jobs.index')->name('company.jobs');
        Route::livewire('jobs/create', 'pages::company.jobs.form')->name('company.jobs.create');
        Route::livewire('jobs/{job}/edit', 'pages::company.jobs.form')->name('company.jobs.edit');
        Route::livewire('jobs/{job}/applications', 'pages::company.jobs.applications')->whereNumber('job')->name('company.jobs.applications');
        Route::livewire('candidates', 'pages::company.candidates')->name('company.candidates');
        // CV-ul primit la o candidatură, chiar dacă e privat pe web
        Route::controller(ApplicationResumeController::class)->prefix('applications/{application}')->whereNumber('application')->group(function () {
            Route::get('cv', 'show')->name('company.applications.cv');
            Route::get('cv/pdf', 'pdf')->middleware('throttle:resume-pdf')->name('company.applications.pdf');
            Route::get('cv/photo', 'photo')->name('company.applications.photo');
        });
        Route::livewire('api-tokens', 'pages::company.api-tokens')->name('company.api-tokens');
    });

    // Administrare
    Route::middleware('can:admin')->prefix('admin')->group(function () {
        Route::livewire('/', 'pages::admin.index')->name('admin.index');
        Route::livewire('users', 'pages::admin.users')->name('admin.users');
        Route::livewire('companies', 'pages::admin.companies')->name('admin.companies');
        Route::livewire('companies/{company}', 'pages::admin.company')->name('admin.companies.show');
        Route::livewire('jobs', 'pages::admin.jobs')->name('admin.jobs');
        Route::livewire('notification-job', 'pages::admin.notifications')->name('admin.notifications');
        Route::livewire('notification-job/{log}', 'pages::admin.notification')->name('admin.notifications.show');
        Route::livewire('settings', 'pages::admin.settings')->name('admin.settings');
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
