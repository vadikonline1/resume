<?php

use App\Http\Middleware\SecurityHeaders;
use App\Models\User;
use App\Support\Captcha;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;

// Fără chei în config, testele pornesc cu protecția dezactivată (indiferent de .env-ul local).
beforeEach(function () {
    config([
        'captcha.provider' => null,
        'captcha.providers.turnstile.site_key' => null,
        'captcha.providers.turnstile.secret' => null,
        'captcha.providers.recaptcha.site_key' => null,
        'captcha.providers.recaptcha.secret' => null,
    ]);
});

function captchaTurnstile(): void
{
    config(['captcha.providers.turnstile.site_key' => 'ts-site', 'captcha.providers.turnstile.secret' => 'ts-secret']);
}

function captchaRecaptcha(): void
{
    config(['captcha.providers.recaptcha.site_key' => 'g-site', 'captcha.providers.recaptcha.secret' => 'g-secret']);
}

test('without keys the captcha is off and nothing is rendered', function () {
    expect(Captcha::enabled())->toBeFalse();

    $this->get(route('login'))->assertOk()->assertDontSee('data-captcha', false);

    expect(SecurityHeaders::policy())
        ->not->toContain('challenges.cloudflare.com')
        ->not->toContain('google.com');
});

test('a provider counts only when both its keys are set', function () {
    config(['captcha.providers.turnstile.site_key' => 'ts-site']);
    expect(Captcha::provider())->toBeNull();

    config(['captcha.providers.recaptcha.secret' => 'g-secret']);
    expect(Captcha::provider())->toBeNull();
});

test('turnstile is the default and CAPTCHA_PROVIDER chooses when both are set', function () {
    captchaTurnstile();
    captchaRecaptcha();

    expect(Captcha::provider())->toBe('turnstile');

    config(['captcha.provider' => 'recaptcha']);
    expect(Captcha::provider())->toBe('recaptcha');
});

test('a preferred provider without its keys falls back to the configured one', function () {
    captchaRecaptcha();
    config(['captcha.provider' => 'turnstile']);

    expect(Captcha::provider())->toBe('recaptcha');
});

test('the login page renders the turnstile widget with the site key only', function () {
    captchaTurnstile();

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('data-test="captcha"', false)
        ->assertSee('data-captcha-provider="turnstile"', false)
        ->assertSee('data-captcha-sitekey="ts-site"', false)
        ->assertSee('https://challenges.cloudflare.com/turnstile/v0/api.js', false)
        ->assertDontSee('ts-secret');
});

test('login without a token is refused before the provider is asked', function () {
    captchaTurnstile();
    Http::fake();
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors('captcha');

    $this->assertGuest();
    Http::assertNothingSent();
});

test('login with a token the provider rejects is refused', function () {
    captchaTurnstile();
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']])]);
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
        'cf-turnstile-response' => 'bad-token',
    ])->assertSessionHasErrors('captcha');

    $this->assertGuest();
});

test('login with a token the provider accepts goes on as usual', function () {
    captchaTurnstile();
    Http::fake(['challenges.cloudflare.com/*' => Http::response(['success' => true])]);
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
        'cf-turnstile-response' => 'good-token',
    ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();

    Http::assertSent(fn (HttpRequest $request) => $request->url() === 'https://challenges.cloudflare.com/turnstile/v0/siteverify'
        && $request->data()['secret'] === 'ts-secret'
        && $request->data()['response'] === 'good-token');
});

test('verification fails closed when the provider does not answer', function () {
    captchaTurnstile();
    Http::fake(fn () => throw new ConnectionException('timeout'));
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
        'cf-turnstile-response' => 'some-token',
    ])->assertSessionHasErrors('captcha');

    $this->assertGuest();
});

test('recaptcha is verified against Google with its own field', function () {
    captchaRecaptcha();
    Http::fake(['www.google.com/*' => Http::response(['success' => true])]);
    $user = User::factory()->create();

    $this->get(route('login'))
        ->assertSee('data-captcha-provider="recaptcha"', false)
        ->assertSee('https://www.google.com/recaptcha/api.js', false);

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
        'g-recaptcha-response' => 'g-token',
    ])->assertSessionHasNoErrors();

    $this->assertAuthenticated();

    Http::assertSent(fn (HttpRequest $request) => $request->url() === 'https://www.google.com/recaptcha/api/siteverify'
        && $request->data()['secret'] === 'g-secret'
        && $request->data()['response'] === 'g-token');
});

test('registration is protected too', function () {
    captchaTurnstile();
    Http::fake();

    $this->post(route('register.store'), [
        'account_type' => 'person',
        'name' => 'Bot Test',
        'email' => 'bot@example.test',
        'password' => 'Parola-foarte-lunga-1',
        'password_confirmation' => 'Parola-foarte-lunga-1',
    ])->assertSessionHasErrors('captcha');

    $this->assertDatabaseMissing('users', ['email' => 'bot@example.test']);
    Http::assertNothingSent();
});

test('password reset requests are protected too', function () {
    captchaTurnstile();
    Http::fake();

    $this->post(route('password.email'), ['email' => 'nobody@example.test'])
        ->assertSessionHasErrors('captcha');

    Http::assertNothingSent();
});

test('the content security policy allows only the active provider', function () {
    captchaTurnstile();

    expect(SecurityHeaders::policy())
        ->toContain("script-src 'self' 'unsafe-inline' 'unsafe-eval' https://challenges.cloudflare.com")
        ->toContain("frame-src 'self' https://challenges.cloudflare.com")
        ->not->toContain('google.com');

    $this->get(route('login'))->assertHeader('Content-Security-Policy', SecurityHeaders::policy());
});

test('the admin settings page offers the captcha keys', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get('/admin/settings')
        ->assertOk()
        ->assertSee('TURNSTILE_SECRET')
        ->assertSee('RECAPTCHA_SITE_KEY')
        ->assertSee('CAPTCHA_PROVIDER');
});
