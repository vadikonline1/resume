<?php

namespace App\Providers;

use App\Models\ApiToken;
use App\Models\User;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecurityScheme;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\Sanctum;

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

        // Tokenurile companiilor au coloana company_id (docs/PLAN.md §4).
        Sanctum::usePersonalAccessTokenModel(ApiToken::class);

        // Documentația API e publică (/docs/api), ca să o poată citi integratorii fără cont.
        Gate::define('viewScramble', fn (?User $user = null): bool => true);
        Gate::define('viewApiDocs', fn (?User $user = null): bool => true);

        // Tokenul Bearer din Sanctum apare în specificație (anunțurile publice nu cer token).
        Scramble::afterOpenApiGenerated(function (OpenApi $openApi): void {
            $openApi->secure(SecurityScheme::http('bearer'));
        });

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

        // Mesajul direct către recrutor: aceleași limite ca mesajul de pe CV.
        RateLimiter::for('recruiter-message', fn (Request $request) => [
            Limit::perHour((int) config('resumes.contact.per_hour', 5))->by('recruiter:'.$request->ip().'|'.$request->route('slug')),
            Limit::perDay((int) config('resumes.contact.per_day', 20))->by('recruiter-day:'.$request->ip()),
        ]);

        // PDF-ul public se generează la fiecare cerere (dompdf), deci îl limităm pe IP.
        RateLimiter::for('resume-pdf', fn (Request $request) => Limit::perMinute((int) config('resumes.public_pdf_per_minute', 20))->by((string) $request->ip()));

        // API-ul companiilor: limita pe token (nu pe IP), după autentificare.
        RateLimiter::for('api-company', function (Request $request) {
            $token = $request->user()?->currentAccessToken();
            $key = $token instanceof ApiToken ? 'token:'.$token->getKey() : 'ip:'.$request->ip();

            return Limit::perMinute((int) config('api.rate_limit.company_per_minute'))->by('api-company:'.$key);
        });

        // Anunțurile publice din API: limita pe IP.
        RateLimiter::for('api-public', fn (Request $request) => Limit::perMinute((int) config('api.rate_limit.public_per_minute'))->by('api-public:'.$request->ip()));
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
