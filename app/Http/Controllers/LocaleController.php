<?php

namespace App\Http\Controllers;

use App\Enums\Locale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class LocaleController extends Controller
{
    /**
     * Schimbă limba interfeței (sesiune + preferința contului) și revine la pagina anterioară.
     */
    public function __invoke(Request $request, string $lang): RedirectResponse
    {
        $locale = Locale::from($lang);

        $request->session()->put('locale', $locale->value);
        $request->user()?->forceFill(['locale' => $locale->value])->save();

        $previous = url()->previous();
        $base = url('/');

        // Dacă pagina anterioară avea prefix de limbă, trecem pe varianta în limba nouă.
        if (str_starts_with($previous, $base)) {
            $path = '/'.ltrim(substr($previous, strlen($base)), '/');
            $pattern = '#^/('.implode('|', Locale::values()).')(?=/|$|\?)#';

            if (preg_match($pattern, $path)) {
                return redirect(preg_replace($pattern, '/'.$locale->value, $path) ?? '/');
            }

            if ($path === route('locale.switch', $locale->value, false)) {
                return redirect()->route('home');
            }

            return redirect($path);
        }

        return redirect()->route('home');
    }
}
