<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Antetele de securitate pentru fiecare răspuns (docs/PLAN.md §12): CSP, HSTS (doar pe HTTPS),
 * anti-clickjacking, fără MIME sniffing, politică de referrer și de permisiuni a browserului.
 *
 * Antetele deja setate de un controller (ex. Cache-Control la PDF) nu se suprascriu.
 */
class SecurityHeaders
{
    /** Politica de conținut. 'unsafe-eval' e cerut de Alpine (inclus în Livewire și Flux). */
    public const CONTENT_SECURITY_POLICY = "default-src 'self'; "
        ."script-src 'self' 'unsafe-inline' 'unsafe-eval'; "
        ."style-src 'self' 'unsafe-inline'; "
        ."img-src 'self' data: blob:; "
        ."font-src 'self' data:; "
        ."connect-src 'self'; "
        ."frame-src 'self'; "
        ."frame-ancestors 'none'; "
        ."object-src 'none'; "
        ."base-uri 'self'; "
        ."form-action 'self'";

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $defaults = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ];

        if (config('security.csp')) {
            $defaults['Content-Security-Policy'] = self::CONTENT_SECURITY_POLICY;
        }

        if (config('security.hsts') && $request->isSecure()) {
            $defaults['Strict-Transport-Security'] = 'max-age='.(int) config('security.hsts_max_age').'; includeSubDomains';
        }

        foreach ($defaults as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
