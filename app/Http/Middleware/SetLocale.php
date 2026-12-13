<?php

namespace App\Http\Middleware;

use App\Enums\Locale;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Alege limba interfeței, în ordinea:
 * prefixul /{locale} din URL → preferința utilizatorului → sesiune → Accept-Language → APP_LOCALE.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $routeLocale = Locale::tryFrom((string) $request->route('locale'));

        if ($routeLocale) {
            $request->route()?->forgetParameter('locale');

            if ($request->hasSession()) {
                $request->session()->put('locale', $routeLocale->value);
            }
        }

        $locale = $routeLocale
            ?? Locale::tryFrom((string) $request->user()?->locale)
            ?? ($request->hasSession() ? Locale::tryFrom((string) $request->session()->get('locale')) : null)
            ?? $this->fromBrowser($request)
            ?? Locale::default();

        App::setLocale($locale->value);
        URL::defaults(['locale' => $locale->value]);

        return $next($request);
    }

    private function fromBrowser(Request $request): ?Locale
    {
        if (! $request->headers->has('Accept-Language')) {
            return null;
        }

        $default = Locale::default()->value;
        $supported = array_values(array_unique([$default, ...Locale::values()]));

        return Locale::tryFrom((string) $request->getPreferredLanguage($supported));
    }
}
