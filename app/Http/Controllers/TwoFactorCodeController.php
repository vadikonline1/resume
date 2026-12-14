<?php

namespace App\Http\Controllers;

use App\Enums\TwoFactorMethod;
use App\Models\User;
use App\Services\TwoFactorCodes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Http\Requests\TwoFactorLoginRequest;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pasul doi la login cu un cod trimis pe email sau Telegram.
 * Utilizatorul „provocat” vine din sesiune (login.id), ca la Fortify.
 */
class TwoFactorCodeController extends Controller
{
    public function send(TwoFactorLoginRequest $request, TwoFactorCodes $codes): RedirectResponse
    {
        $method = $this->method($request, $user = $this->challengedUser($request));

        $result = $codes->send($user, $method, 'login');

        return redirect()->route('two-factor.login')
            ->with('two_factor_method', $method->value)
            ->with('two_factor_code_sent', $result === 'sent')
            ->withErrors(match ($result) {
                'throttled' => ['otp' => __('Too many codes requested. Try again in a few minutes.')],
                'failed' => ['otp' => __('We could not send the code. Try another method.')],
                default => [],
            });
    }

    public function verify(TwoFactorLoginRequest $request, TwoFactorCodes $codes): Response
    {
        $user = $this->challengedUser($request);
        $method = $this->method($request, $user);

        $request->validate(['otp' => ['required', 'string', 'max:10']]);

        if (! $codes->verify($user, $method, 'login', (string) $request->input('otp'))) {
            return redirect()->route('two-factor.login')
                ->with('two_factor_method', $method->value)
                ->with('two_factor_code_sent', true)
                ->withErrors(['otp' => __('The code is invalid or has expired.')]);
        }

        Auth::guard(config('fortify.guard'))->login($user, $request->remember());
        $request->session()->forget('login.id');
        $request->session()->regenerate();

        return app(TwoFactorLoginResponse::class)->toResponse($request);
    }

    private function challengedUser(TwoFactorLoginRequest $request): User
    {
        abort_unless($request->hasChallengedUser(), 404);

        /** @var User $user */
        $user = $request->challengedUser();

        return $user;
    }

    private function method(TwoFactorLoginRequest $request, User $user): TwoFactorMethod
    {
        $method = TwoFactorMethod::tryFrom((string) $request->input('method'));

        abort_unless($method && $method->sendsCode() && in_array($method, $user->twoFactorMethods(), true), 422);

        return $method;
    }
}
