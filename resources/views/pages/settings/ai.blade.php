<?php

use App\Ai\AiAccessResolver;
use App\Ai\AiConnectionTest;
use App\Ai\AiSource;
use App\Ai\AiUnavailable;
use App\Enums\AiProvider;
use App\Models\AiSetting;
use App\Models\AiUsage;
use Flux\Flux;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('AI agent')] class extends Component {
    /** platform = agentul platformei (contra cost, cu plafon); own = cheia proprie a utilizatorului */
    public string $mode = 'platform';

    public string $provider = 'anthropic';

    public string $model = '';

    /** Cheia nu se reafișează: câmpul rămâne gol, iar cheia salvată se vede doar ca „salvată”. */
    public string $apiKey = '';

    public bool $consent = false;

    public function mount(): void
    {
        $setting = $this->setting();

        $this->mode = $setting->hasOwnKey() ? 'own' : 'platform';
        $this->provider = $setting->provider?->value ?? AiProvider::Anthropic->value;
        $this->model = (string) $setting->model;
        $this->consent = $setting->consent_at !== null;
    }

    /**
     * Setările utilizatorului (cele salvate sau unele goale, pentru a fi completate la salvare).
     */
    private function setting(): AiSetting
    {
        return AiSetting::query()->firstOrNew(['user_id' => auth()->id()]);
    }

    /**
     * Ce AI se folosește acum (după ce s-a salvat), sau de ce nu se poate folosi.
     *
     * @return array{source: ?AiSource, remaining: ?int, error: ?string}
     */
    #[Computed]
    public function access(): array
    {
        try {
            $access = app(AiAccessResolver::class)->resolve(auth()->user());

            return ['source' => $access->source, 'remaining' => $access->remaining, 'error' => null];
        } catch (AiUnavailable $e) {
            return ['source' => null, 'remaining' => null, 'error' => $e->getMessage()];
        }
    }

    #[Computed]
    public function savedSetting(): AiSetting
    {
        return $this->setting();
    }

    #[Computed]
    public function platformUsed(): int
    {
        return AiUsage::platformEvaluationsThisMonth(auth()->user());
    }

    public function save(): void
    {
        $this->validate([
            'mode' => ['required', Rule::in(['platform', 'own'])],
            'provider' => ['required_if:mode,own', Rule::enum(AiProvider::class)],
            'model' => ['nullable', 'string', 'max:120'],
            'apiKey' => ['nullable', 'string', 'max:300'],
        ]);

        $setting = $this->setting();
        $setting->user_id = auth()->id();
        $key = trim($this->apiKey);

        if ($this->mode === 'own') {
            if ($key === '' && ! $setting->hasOwnKey()) {
                $this->addError('apiKey', __('Paste your API key.'));

                return;
            }

            $provider = AiProvider::from($this->provider);
            $changed = $key !== '' || $setting->provider !== $provider;

            $setting->provider = $provider;
            $setting->model = trim($this->model) !== '' ? trim($this->model) : $provider->defaultModel();
            if ($key !== '') {
                $setting->api_key = $key;
            }
            if ($changed) {
                $setting->last_tested_at = null;
                $setting->last_test_ok = null;
            }
        } else {
            // Agentul platformei: cheia și modelul propriu se șterg, consimțământul rămâne ce a ales utilizatorul.
            $setting->provider = null;
            $setting->model = null;
            $setting->api_key = null;
            $setting->last_tested_at = null;
            $setting->last_test_ok = null;
        }

        $setting->consent_at = $this->consent ? ($setting->consent_at ?? now()) : null;
        $setting->save();

        $this->apiKey = '';
        unset($this->access, $this->savedSetting);

        Flux::toast(variant: 'success', text: __('Your AI settings were saved.'));
    }

    public function testConnection(): void
    {
        $setting = AiSetting::query()->where('user_id', auth()->id())->first();

        if (! $setting?->hasOwnKey()) {
            Flux::toast(variant: 'danger', text: __('Save your own key first.'));

            return;
        }

        $result = app(AiConnectionTest::class)->run($setting);
        unset($this->savedSetting);

        Flux::toast(variant: $result['ok'] ? 'success' : 'danger', text: $result['message']);
    }

    public function removeKey(): void
    {
        $setting = $this->setting();
        $setting->user_id = auth()->id();
        $setting->provider = null;
        $setting->model = null;
        $setting->api_key = null;
        $setting->last_tested_at = null;
        $setting->last_test_ok = null;
        $setting->save();

        $this->mode = 'platform';
        $this->apiKey = '';
        unset($this->access, $this->savedSetting);

        Flux::toast(variant: 'success', text: __('Your key was removed. The platform AI is used now.'));
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('AI agent') }}</flux:heading>

    <x-pages::settings.layout :heading="__('AI agent')" :subheading="__('Use your own AI key, or the platform AI with a monthly limit')">
        <form wire:submit="save" class="space-y-6" data-test="ai-settings-form">
            <flux:radio.group wire:model.live="mode" :label="__('Which AI should the platform use for you?')" data-test="ai-mode">
                <flux:radio value="platform" :label="__('Platform AI, with a monthly limit')" data-test="ai-mode-platform" />
                <flux:radio value="own" :label="__('My own AI key')" data-test="ai-mode-own" />
            </flux:radio.group>

            @if ($mode === 'platform')
                <flux:text size="sm" data-test="ai-platform-info">
                    {{ __('No key needed. You get :limit AI evaluations a month. You have used :used so far this month.', ['limit' => config('ai.platform.monthly_limit'), 'used' => $this->platformUsed]) }}
                </flux:text>
            @else
                <flux:select wire:model="provider" :label="__('Provider')" data-test="ai-provider">
                    @foreach (AiProvider::cases() as $option)
                        <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:input wire:model="model" :label="__('Model')" :placeholder="$provider === 'openai' ? 'gpt-5-mini' : 'claude-haiku-5-5'" data-test="ai-model" />

                <flux:input type="password" wire:model="apiKey" autocomplete="off" :label="__('API key')" :placeholder="$this->savedSetting->hasOwnKey() ? __('Saved. Leave empty to keep the current key.') : __('Paste your key')" data-test="ai-key" />

                <flux:text size="sm">
                    {{ __('The key is stored encrypted and is never shown again. Requests go to the provider directly from the server.') }}
                </flux:text>

                @if ($this->savedSetting->last_tested_at)
                    <flux:text size="sm" data-test="ai-last-test">
                        {{ $this->savedSetting->last_test_ok ? __('The last test worked.') : __('The last test failed.') }}
                    </flux:text>
                @endif
            @endif

            <flux:checkbox wire:model="consent" data-test="ai-consent" :label="__('I accept that the job description, the CV text and the candidate message are sent to the AI provider when I ask for an evaluation. Contact details of candidates are not sent.')" />

            <flux:text size="sm">
                {{ __('AI only recommends. A person decides every hiring step.') }}
            </flux:text>

            @if ($this->access['error'])
                <flux:callout variant="warning" icon="exclamation-triangle" data-test="ai-status-error">
                    <flux:callout.text>{{ $this->access['error'] }}</flux:callout.text>
                </flux:callout>
            @else
                <flux:callout variant="success" icon="check-circle" data-test="ai-status-ok">
                    <flux:callout.text>
                        @if ($this->access['source'] === AiSource::Own)
                            {{ __('Your own key is used for evaluations.') }}
                        @else
                            {{ __('Platform AI is used. :count evaluations left this month.', ['count' => $this->access['remaining']]) }}
                        @endif
                    </flux:callout.text>
                </flux:callout>
            @endif

            <div class="flex flex-wrap items-center gap-3">
                <flux:button type="submit" variant="primary" data-test="ai-save">{{ __('Save') }}</flux:button>

                @if ($mode === 'own' && $this->savedSetting->hasOwnKey())
                    <flux:button type="button" wire:click="testConnection" icon="signal" data-test="ai-test">{{ __('Test the connection') }}</flux:button>
                    <flux:button type="button" variant="danger" wire:click="removeKey" wire:confirm="{{ __('Remove your key? The platform AI will be used instead.') }}" data-test="ai-remove-key">{{ __('Remove my key') }}</flux:button>
                @endif
            </div>
        </form>
    </x-pages::settings.layout>
</section>
