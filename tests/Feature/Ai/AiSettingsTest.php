<?php

use App\Models\AiSetting;
use App\Models\AiUsage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->user = User::factory()->create();
});

test('own key is stored encrypted and never shown again', function () {
    Livewire::actingAs($this->user)
        ->test('pages::settings.ai')
        ->set('mode', 'own')
        ->set('provider', 'anthropic')
        ->set('apiKey', 'sk-ant-secret-123')
        ->set('consent', true)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('apiKey', '');

    $raw = DB::table('ai_settings')->where('user_id', $this->user->id)->value('api_key');

    expect($raw)->not->toBe('sk-ant-secret-123')
        ->and(AiSetting::query()->where('user_id', $this->user->id)->first()->api_key)->toBe('sk-ant-secret-123')
        ->and(AiSetting::query()->where('user_id', $this->user->id)->first()->model)->toBe('claude-haiku-5-5');
});

test('own mode needs a key the first time', function () {
    Livewire::actingAs($this->user)
        ->test('pages::settings.ai')
        ->set('mode', 'own')
        ->set('provider', 'openai')
        ->set('consent', true)
        ->call('save')
        ->assertHasErrors(['apiKey']);

    expect(AiSetting::query()->where('user_id', $this->user->id)->exists())->toBeFalse();
});

test('consent is stored when accepted and cleared when withdrawn', function () {
    $component = Livewire::actingAs($this->user)->test('pages::settings.ai')->set('consent', true)->call('save');

    expect(AiSetting::query()->where('user_id', $this->user->id)->first()->consent_at)->not->toBeNull();

    $component->set('consent', false)->call('save');

    expect(AiSetting::query()->where('user_id', $this->user->id)->first()->consent_at)->toBeNull();
});

test('a successful connection test is recorded and counted as a test', function () {
    AiSetting::query()->create([
        'user_id' => $this->user->id,
        'provider' => 'anthropic',
        'model' => 'claude-haiku-5-5',
        'api_key' => 'sk-ant-secret-123',
        'consent_at' => now(),
    ]);

    Http::fake(['api.anthropic.com/*' => Http::response([
        'stop_reason' => 'end_turn',
        'content' => [['type' => 'text', 'text' => '{"ok": true}']],
        'usage' => ['input_tokens' => 20, 'output_tokens' => 5],
    ])]);

    Livewire::actingAs($this->user)->test('pages::settings.ai')->call('testConnection');

    $setting = AiSetting::query()->where('user_id', $this->user->id)->first();

    expect($setting->last_test_ok)->toBeTrue()
        ->and($setting->last_tested_at)->not->toBeNull()
        ->and(AiUsage::query()->where('purpose', AiUsage::PURPOSE_TEST)->where('source', 'own')->count())->toBe(1);

    Http::assertSent(fn ($request) => $request->hasHeader('x-api-key', 'sk-ant-secret-123'));
});

test('a rejected key is reported as a failed test', function () {
    AiSetting::query()->create([
        'user_id' => $this->user->id,
        'provider' => 'openai',
        'model' => 'gpt-5-mini',
        'api_key' => 'sk-wrong',
        'consent_at' => now(),
    ]);

    Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'bad key']], 401)]);

    Livewire::actingAs($this->user)->test('pages::settings.ai')->call('testConnection');

    expect(AiSetting::query()->where('user_id', $this->user->id)->first()->last_test_ok)->toBeFalse();
});

test('removing the key switches back to the platform AI', function () {
    AiSetting::query()->create([
        'user_id' => $this->user->id,
        'provider' => 'anthropic',
        'model' => 'claude-haiku-5-5',
        'api_key' => 'sk-ant-secret-123',
        'consent_at' => now(),
    ]);

    Livewire::actingAs($this->user)
        ->test('pages::settings.ai')
        ->call('removeKey')
        ->assertSet('mode', 'platform');

    $setting = AiSetting::query()->where('user_id', $this->user->id)->first();

    expect($setting->api_key)->toBeNull()
        ->and($setting->provider)->toBeNull()
        ->and($setting->consent_at)->not->toBeNull();
});
