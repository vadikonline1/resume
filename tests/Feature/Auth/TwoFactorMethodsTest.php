<?php

use App\Enums\TwoFactorMethod;
use App\Models\User;
use App\Notifications\TwoFactorCodeNotification;
use App\Services\TwoFactorCodes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    config([
        'services.telegram.bot_token' => '123:TEST',
        'services.telegram.bot_username' => 'resume_test_bot',
    ]);
});

function codeFromNotification(User $user): string
{
    $code = null;
    Notification::assertSentTo($user, TwoFactorCodeNotification::class, function (TwoFactorCodeNotification $n) use (&$code) {
        $code = $n->code;

        return true;
    });

    return $code;
}

test('a user with email codes enabled is challenged and can log in with the emailed code', function () {
    Notification::fake();
    $user = User::factory()->create(['two_factor_email_enabled_at' => now()]);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.login'));

    $this->get(route('two-factor.login'))->assertOk()->assertSee('data-test="two-factor-panel-email"', false);

    $this->post(route('two-factor.code.send'), ['method' => 'email'])
        ->assertRedirect(route('two-factor.login'));

    $code = codeFromNotification($user);

    $this->post(route('two-factor.code.verify'), ['method' => 'email', 'otp' => $code])
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});

test('a wrong code is rejected and the code is single use', function () {
    Notification::fake();
    $user = User::factory()->create(['two_factor_email_enabled_at' => now()]);
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $this->post(route('two-factor.code.send'), ['method' => 'email']);
    $code = codeFromNotification($user);

    $this->post(route('two-factor.code.verify'), ['method' => 'email', 'otp' => '000000'])
        ->assertSessionHasErrors('otp');
    $this->assertGuest();

    $this->post(route('two-factor.code.verify'), ['method' => 'email', 'otp' => $code])
        ->assertRedirect(route('dashboard', absolute: false));

    auth()->logout();
    expect(Cache::has('2fa-code:login:'.$user->id.':email'))->toBeFalse();
});

test('after five wrong attempts the code is burned', function () {
    Notification::fake();
    $user = User::factory()->create();
    $codes = app(TwoFactorCodes::class);

    $codes->send($user, TwoFactorMethod::Email, 'login');
    $code = codeFromNotification($user);

    for ($i = 0; $i < TwoFactorCodes::MAX_ATTEMPTS; $i++) {
        expect($codes->verify($user, TwoFactorMethod::Email, 'login', '111111'))->toBeFalse();
    }

    // Chiar și codul corect nu mai merge după ce s-a epuizat numărul de încercări.
    expect($codes->verify($user, TwoFactorMethod::Email, 'login', $code))->toBeFalse();
});

test('telegram codes are sent through the bot to the saved telegram id', function () {
    Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);
    $user = User::factory()->create(['telegram_id' => '987654321', 'two_factor_telegram_enabled_at' => now()]);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $this->post(route('two-factor.code.send'), ['method' => 'telegram'])
        ->assertSessionHas('two_factor_code_sent', true);

    Http::assertSent(fn ($request) => str_contains($request->url(), 'sendMessage')
        && $request['chat_id'] === '987654321'
        && preg_match('/\b\d{6}\b/', $request['text']) === 1);
});

test('telegram cannot be used without a saved id or a configured bot', function () {
    $user = User::factory()->create(['telegram_id' => null, 'two_factor_telegram_enabled_at' => now()]);

    expect($user->twoFactorMethods())->not->toContain(TwoFactorMethod::Telegram);

    config(['services.telegram.bot_token' => null]);
    $user->update(['telegram_id' => '987654321']);
    expect($user->fresh()->twoFactorMethods())->not->toContain(TwoFactorMethod::Telegram);
});

test('the challenge can only use methods the user has enabled', function () {
    Notification::fake();
    $user = User::factory()->create(['two_factor_email_enabled_at' => now()]);
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    $this->post(route('two-factor.code.send'), ['method' => 'telegram'])->assertStatus(422);
    Notification::assertNothingSent();
});

test('users can enable email codes after confirming a code sent to their address', function () {
    Notification::fake();
    $user = User::factory()->create();

    Livewire::actingAs($user)->test('pages::settings.two-factor-methods')
        ->call('sendCode', 'email')
        ->assertSet('pendingMethod', 'email');

    $code = codeFromNotification($user);

    Livewire::actingAs($user)->test('pages::settings.two-factor-methods')
        ->call('sendCode', 'email')
        ->set('code', '000000')
        ->call('confirm')
        ->assertHasErrors('code');

    $component = Livewire::actingAs($user)->test('pages::settings.two-factor-methods')
        ->call('sendCode', 'email')
        ->set('code', codeFromNotification($user))
        ->call('confirm')
        ->assertHasNoErrors();

    expect($user->fresh()->twoFactorMethods())->toContain(TwoFactorMethod::Email);
});

test('telegram cannot be enabled without an id, and the profile saves a valid id', function () {
    $user = User::factory()->create(['telegram_id' => null]);

    Livewire::actingAs($user)->test('pages::settings.two-factor-methods')
        ->call('sendCode', 'telegram')
        ->assertHasErrors('code');

    Livewire::actingAs($user)->test('pages::settings.profile')
        ->set('telegram_id', 'abc')
        ->call('updateProfileInformation')
        ->assertHasErrors('telegram_id');

    Livewire::actingAs($user)->test('pages::settings.profile')
        ->set('telegram_id', ' 123456789 ')
        ->call('updateProfileInformation')
        ->assertHasNoErrors();

    expect($user->fresh()->telegram_id)->toBe('123456789');
});

test('the telegram poll replies to /start with the chat id', function () {
    Http::fake([
        'api.telegram.org/*/getUpdates*' => Http::response(['ok' => true, 'result' => [
            ['update_id' => 10, 'message' => ['chat' => ['id' => 555000111, 'type' => 'private']]],
            ['update_id' => 11, 'message' => ['chat' => ['id' => -100, 'type' => 'group']]],
        ]]),
        'api.telegram.org/*/sendMessage' => Http::response(['ok' => true]),
    ]);

    $this->artisan('telegram:poll', ['--timeout' => 0])->assertSuccessful();

    Http::assertSentCount(2);
    Http::assertSent(fn ($r) => str_contains($r->url(), 'sendMessage') && (string) $r['chat_id'] === '555000111');
    expect(Cache::get('telegram:updates-offset'))->toBe(12);
});

test('admins can confirm an email manually and reset two-factor', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->unverified()->create([
        'two_factor_secret' => encrypt('s'),
        'two_factor_confirmed_at' => now(),
        'two_factor_email_enabled_at' => now(),
    ]);

    Livewire::actingAs($admin)->test('pages::admin.users')
        ->call('verifyEmail', $user->id);
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();

    Livewire::actingAs($admin)->test('pages::admin.users')
        ->call('resetTwoFactor', $user->id);
    expect($user->fresh()->requiresTwoFactor())->toBeFalse();
});
