<?php

use App\Enums\TwoFactorMethod;
use App\Services\TelegramBot;
use App\Services\TwoFactorCodes;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Component;

new class extends Component {
    #[Locked]
    public ?string $pendingMethod = null;

    public string $code = '';

    #[Computed]
    public function telegramConfigured(): bool
    {
        return app(TelegramBot::class)->isConfigured();
    }

    public function isEnabled(string $method): bool
    {
        return in_array(TwoFactorMethod::from($method), Auth::user()->twoFactorMethods(), true);
    }

    /**
     * Activarea unei metode cere confirmarea cu un cod trimis chiar pe acel canal.
     */
    public function sendCode(string $method, TwoFactorCodes $codes): void
    {
        $method = TwoFactorMethod::from($method);
        abort_unless($method->sendsCode(), 422);

        if ($method === TwoFactorMethod::Telegram && (! $this->telegramConfigured || blank(Auth::user()->telegram_id))) {
            $this->addError('code', __('Add your Telegram ID in your profile first.'));

            return;
        }

        $result = $codes->send(Auth::user(), $method, 'setup');

        if ($result !== 'sent') {
            $this->addError('code', $result === 'throttled'
                ? __('Too many codes requested. Try again in a few minutes.')
                : __('We could not send the code. Check that you started our bot and that the Telegram ID is correct.'));

            return;
        }

        $this->pendingMethod = $method->value;
        $this->code = '';
        $this->resetErrorBag();

        Flux::toast(text: __('The code was sent. It expires in :minutes minutes.', ['minutes' => TwoFactorCodes::TTL_MINUTES]));
    }

    public function confirm(TwoFactorCodes $codes): void
    {
        $method = TwoFactorMethod::tryFrom((string) $this->pendingMethod);
        abort_unless($method && $method->sendsCode(), 422);

        $this->validate(['code' => ['required', 'string', 'max:10']], [], ['code' => __('code')]);

        if (! $codes->verify(Auth::user(), $method, 'setup', $this->code)) {
            $this->addError('code', __('The code is invalid or has expired.'));

            return;
        }

        Auth::user()->forceFill([$this->column($method) => now()])->save();

        $this->pendingMethod = null;
        $this->code = '';

        Flux::toast(variant: 'success', text: __(':method enabled for two-factor authentication.', ['method' => $method->label()]));
    }

    public function cancel(): void
    {
        $this->pendingMethod = null;
        $this->code = '';
        $this->resetErrorBag();
    }

    public function disable(string $method): void
    {
        $method = TwoFactorMethod::from($method);
        abort_unless($method->sendsCode(), 422);

        Auth::user()->forceFill([$this->column($method) => null])->save();

        Flux::toast(text: __(':method disabled for two-factor authentication.', ['method' => $method->label()]));
    }

    private function column(TwoFactorMethod $method): string
    {
        return $method === TwoFactorMethod::Email ? 'two_factor_email_enabled_at' : 'two_factor_telegram_enabled_at';
    }
}; ?>

<div class="flex flex-col gap-3" data-test="two-factor-methods">
    <flux:heading size="sm">{{ __('Other login confirmation methods') }}</flux:heading>
    <flux:text variant="subtle">{{ __('Choose one or more methods. At login you pick which one to use.') }}</flux:text>

    @foreach ([TwoFactorMethod::Email, TwoFactorMethod::Telegram] as $method)
        @php($enabled = $this->isEnabled($method->value))
        <div class="flex flex-col gap-3 rounded-lg border border-zinc-200 p-4 dark:border-zinc-700" wire:key="method-{{ $method->value }}" data-test="two-factor-method-row-{{ $method->value }}">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3">
                    <flux:icon :name="$method === TwoFactorMethod::Email ? 'envelope' : 'paper-airplane'" class="size-5 text-zinc-500" />
                    <div>
                        <div class="font-medium">{{ $method === TwoFactorMethod::Email ? __('Code by email') : __('Code on Telegram') }}</div>
                        <flux:text class="text-xs">
                            @if ($method === TwoFactorMethod::Email)
                                {{ auth()->user()->email }}
                            @elseif (! $this->telegramConfigured)
                                {{ __('The Telegram bot is not configured yet.') }}
                            @elseif (blank(auth()->user()->telegram_id))
                                {{ __('Add your Telegram ID in your profile first.') }}
                                <flux:link :href="route('profile.edit')" wire:navigate>{{ __('Profile') }}</flux:link>
                            @else
                                {{ __('Telegram ID: :id', ['id' => auth()->user()->telegram_id]) }}
                            @endif
                        </flux:text>
                    </div>
                </div>

                @if ($enabled)
                    <div class="flex items-center gap-2">
                        <flux:badge color="green" size="sm">{{ __('Enabled') }}</flux:badge>
                        <flux:button size="sm" variant="ghost" wire:click="disable('{{ $method->value }}')" data-test="two-factor-disable-{{ $method->value }}">{{ __('Disable') }}</flux:button>
                    </div>
                @elseif ($method === TwoFactorMethod::Email || ($this->telegramConfigured && filled(auth()->user()->telegram_id)))
                    <flux:button size="sm" variant="primary" wire:click="sendCode('{{ $method->value }}')" data-test="two-factor-enable-{{ $method->value }}">{{ __('Enable') }}</flux:button>
                @endif
            </div>

            @if ($pendingMethod === $method->value)
                <form wire:submit="confirm" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                    <flux:input wire:model="code" :label="__('Enter the code we sent you')" inputmode="numeric" autocomplete="one-time-code" maxlength="10" class="sm:max-w-48" data-test="two-factor-setup-code" />
                    <flux:button type="submit" variant="primary" data-test="two-factor-setup-confirm">{{ __('Confirm') }}</flux:button>
                    <flux:button type="button" variant="ghost" wire:click="cancel">{{ __('Cancel') }}</flux:button>
                </form>
            @endif
        </div>
    @endforeach

    @error('code')
        <flux:text color="red" data-test="two-factor-methods-error">{{ $message }}</flux:text>
    @enderror
</div>
