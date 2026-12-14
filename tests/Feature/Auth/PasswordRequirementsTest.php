<?php

use App\Support\PasswordRequirements;
use Illuminate\Validation\Rules\Password;

afterEach(fn () => Password::defaults(null));

test('requirements follow the strict production password rules', function () {
    Password::defaults(fn () => Password::min(12)->mixedCase()->letters()->numbers()->symbols());

    $requirements = collect(PasswordRequirements::all())->keyBy('key');

    expect($requirements->keys()->all())->toBe(['min', 'lower', 'upper', 'number', 'symbol'])
        ->and($requirements['min']['min'])->toBe(12);

    // Aceleași expresii ca regula Password de pe server.
    $passes = fn (string $password, array $rule) => isset($rule['min'])
        ? mb_strlen($password) >= $rule['min']
        : (bool) preg_match('/'.$rule['pattern'].'/u', $password);

    expect($passes('abc', $requirements['upper']))->toBeFalse()
        ->and($passes('aBc', $requirements['upper']))->toBeTrue()
        ->and($passes('Parola123', $requirements['symbol']))->toBeFalse()
        ->and($passes('Parola123!', $requirements['symbol']))->toBeTrue()
        ->and($passes('Parola!', $requirements['number']))->toBeFalse();
});

test('with the default rules only the minimum length is required', function () {
    expect(collect(PasswordRequirements::all())->pluck('key')->all())->toBe(['min']);
});

test('register and reset password pages show the live checklist and lock the button', function () {
    Password::defaults(fn () => Password::min(12)->symbols());

    $this->get(route('register'))
        ->assertOk()
        ->assertSee('data-test="password-requirements"', false)
        ->assertSee('x-bind:disabled="! canSubmit"', false)
        ->assertSee(__('A symbol (e.g. ! @ # ?)'));

    $this->get(route('password.reset', ['token' => 'abc', 'email' => 'a@example.com']))
        ->assertOk()
        ->assertSee('data-test="password-requirements"', false)
        ->assertSee('x-bind:disabled="! canSubmit"', false);
});
