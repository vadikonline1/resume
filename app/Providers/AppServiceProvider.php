<?php

namespace App\Providers;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();

        Gate::define('admin', fn (User $user): bool => $user->isAdmin());

        $this->configureRateLimits();
    }

    /**
     * Limitele pentru paginile publice ale CV-urilor (docs/PLAN.md §12).
     */
    protected function configureRateLimits(): void
    {
        // Formularul „Contactează”: puține mesaje pe CV și pe zi de la același IP.
        RateLimiter::for('resume-contact', fn (Request $request) => [
            Limit::perHour((int) config('resumes.contact.per_hour', 5))->by('cv:'.$request->ip().'|'.$request->route('slug')),
            Limit::perDay((int) config('resumes.contact.per_day', 20))->by('day:'.$request->ip()),
        ]);

        // PDF-ul public se generează la fiecare cerere (dompdf), deci îl limităm pe IP.
        RateLimiter::for('resume-pdf', fn (Request $request) => Limit::perMinute((int) config('resumes.public_pdf_per_minute', 20))->by((string) $request->ip()));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
