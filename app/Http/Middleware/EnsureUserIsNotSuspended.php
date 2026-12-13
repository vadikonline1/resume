<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un cont suspendat de administrator este deconectat la următoarea cerere.
 */
class EnsureUserIsNotSuspended
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->isSuspended()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $message = __('Your account has been suspended. Contact the administrator.');

            if ($request->expectsJson()) {
                abort(403, $message);
            }

            return redirect()->route('login')->with('status', $message);
        }

        return $next($request);
    }
}
