<?php

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;

/**
 * Ca acțiunea Fortify, dar cere al doilea pas pentru orice metodă activă:
 * aplicația de autentificare, codul pe email sau codul pe Telegram.
 */
class RedirectIfTwoFactorRequired extends RedirectIfTwoFactorAuthenticatable
{
    /**
     * @param  Request  $request
     * @param  callable  $next
     * @return mixed
     */
    public function handle($request, $next)
    {
        $user = $this->validateCredentials($request);

        if ($user instanceof User && $user->requiresTwoFactor()) {
            return $this->twoFactorChallengeResponse($request, $user);
        }

        return $next($request);
    }
}
