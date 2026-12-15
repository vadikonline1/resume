<?php

use App\Http\Middleware\EnsureApiTokenIsActive;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureUserIsNotSuspended;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\LogApiRequest;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\VerifyCaptcha;
use App\Support\SecretsEnvironment;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadEnvironmentVariables;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Laravel\Sanctum\Http\Middleware\CheckForAnyAbility;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Antete de securitate pe toate răspunsurile (docs/PLAN.md §12).
        $middleware->append(SecurityHeaders::class);

        $middleware->web(append: [
            SetLocale::class,
            EnsureUserIsNotSuspended::class,
            // Anti-robot (config/captcha.php): doar dacă e configurat reCAPTCHA sau Turnstile.
            VerifyCaptcha::class,
        ]);

        // API-ul companiilor (docs/PLAN.md §4): JSON mereu, jurnal al cererilor, token legat de companie.
        $middleware->api(prepend: [
            ForceJsonResponse::class,
            LogApiRequest::class,
        ]);

        $middleware->alias([
            'role' => EnsureUserHasRole::class,
            'api.company' => EnsureApiTokenIsActive::class,
            'abilities' => CheckAbilities::class,
            'ability' => CheckForAnyAbility::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

// Secretele din ./secrets/resume.env (gestionate din /admin/settings) completează doar
// variabilele lipsă sau goale, după ce .env a fost încărcat.
$app->afterBootstrapping(LoadEnvironmentVariables::class, fn () => SecretsEnvironment::load());

return $app;
