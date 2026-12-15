<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Protecția anti-robot (config/captcha.php): alege providerul activ și verifică tokenul pe server.
 *
 * Verificarea este fail-closed: orice eroare de rețea, răspuns neașteptat sau token lipsă înseamnă „respins”.
 */
final class Captcha
{
    /** Ordinea implicită: primul provider complet configurat (turnstile) câștigă dacă nu e ales altul. */
    public const PROVIDERS = ['turnstile', 'recaptcha'];

    /**
     * Providerul activ (turnstile sau recaptcha), sau null când protecția e dezactivată.
     */
    public static function provider(): ?string
    {
        $configured = array_values(array_filter(
            self::PROVIDERS,
            fn (string $name) => self::isConfigured($name),
        ));

        if ($configured === []) {
            return null;
        }

        $preferred = config('captcha.provider');

        return is_string($preferred) && in_array($preferred, $configured, true)
            ? $preferred
            : $configured[0];
    }

    public static function enabled(): bool
    {
        return self::provider() !== null;
    }

    /**
     * Datele pentru widget: providerul, cheia de site și scriptul. Null când protecția e dezactivată.
     *
     * @return array{provider: string, sitekey: string, script: string}|null
     */
    public static function widget(): ?array
    {
        $provider = self::provider();

        if ($provider === null) {
            return null;
        }

        return [
            'provider' => $provider,
            'sitekey' => (string) config("captcha.providers.{$provider}.site_key"),
            'script' => (string) config("captcha.providers.{$provider}.script_url"),
        ];
    }

    /**
     * Originile pe care le cere providerul activ, pe directive CSP (script, cadre, conexiuni).
     *
     * @return array<string, list<string>>
     */
    public static function cspOrigins(): array
    {
        $provider = self::provider();

        if ($provider === null) {
            return [];
        }

        $origins = array_values((array) config("captcha.providers.{$provider}.origins", []));

        return [
            'script-src' => $origins,
            'frame-src' => $origins,
            'connect-src' => $origins,
        ];
    }

    /**
     * Verifică tokenul trimis de widget. Fără protecție activă întoarce true.
     */
    public static function verify(Request $request): bool
    {
        $provider = self::provider();

        if ($provider === null) {
            return true;
        }

        $field = (string) config("captcha.providers.{$provider}.field");
        $token = $request->input($field);

        if (! is_string($token) || $token === '' || strlen($token) > 4096) {
            return false;
        }

        try {
            $response = Http::asForm()
                ->acceptJson()
                ->timeout(max(1, (int) config('captcha.timeout', 5)))
                ->post((string) config("captcha.providers.{$provider}.verify_url"), array_filter([
                    'secret' => config("captcha.providers.{$provider}.secret"),
                    'response' => $token,
                    'remoteip' => $request->ip(),
                ]));
        } catch (Throwable $e) {
            Log::warning('Verificarea captcha nu a putut fi făcută; cererea a fost refuzată.', [
                'provider' => $provider,
                'error' => $e->getMessage(),
            ]);

            return false;
        }

        if (! $response->successful() || $response->json('success') !== true) {
            Log::info('Verificare captcha respinsă.', [
                'provider' => $provider,
                'codes' => $response->json('error-codes'),
            ]);

            return false;
        }

        return true;
    }

    private static function isConfigured(string $provider): bool
    {
        return filled(config("captcha.providers.{$provider}.site_key"))
            && filled(config("captcha.providers.{$provider}.secret"));
    }
}
