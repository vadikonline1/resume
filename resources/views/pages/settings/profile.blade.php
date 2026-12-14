<?php

use App\Concerns\ProfileValidationRules;
use App\Enums\Locale;
use Illuminate\Validation\Rule;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Profile settings')] class extends Component {
    use ProfileValidationRules;

    public string $name = '';
    public string $email = '';
    public string $locale = '';
    public string $telegram_id = '';

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->name = Auth::user()->name;
        $this->email = Auth::user()->email;
        $this->locale = Auth::user()->locale ?? app()->getLocale();
        $this->telegram_id = (string) Auth::user()->telegram_id;
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        if (config('fortify.lowercase_usernames')) {
            $this->email = Str::lower($this->email);
        }

        $this->telegram_id = trim($this->telegram_id);

        $validated = $this->validate([
            ...$this->profileRules($user->id),
            'locale' => ['required', Rule::enum(Locale::class)],
            // ID-ul numeric al contului Telegram (cel pe care îl afișează botul la /start).
            'telegram_id' => ['nullable', 'string', 'regex:/^-?\d{5,20}$/'],
        ], ['telegram_id.regex' => __('The Telegram ID must contain only digits.')], ['telegram_id' => __('Telegram ID')]);

        $validated['telegram_id'] = filled($validated['telegram_id'] ?? null) ? (string) $validated['telegram_id'] : null;

        $localeChanged = ($user->locale ?? app()->getLocale()) !== $validated['locale'];

        $user->fill($validated);

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
            // Codurile 2FA pe email trebuie confirmate din nou pe adresa nouă.
            $user->two_factor_email_enabled_at = null;
        }

        if ($user->isDirty('telegram_id')) {
            // Un ID nou trebuie confirmat din nou cu un cod trimis de bot.
            $user->two_factor_telegram_enabled_at = null;
        }

        $user->save();

        if ($localeChanged) {
            session()->put('locale', $user->locale);
            app()->setLocale((string) $user->locale);

            // Reîncărcăm pagina ca toată interfața să apară în limba aleasă.
            $this->redirectRoute('profile.edit', navigate: false);

            return;
        }

        Flux::toast(variant: 'success', text: __('Profile updated.'));
    }

    /**
     * Send an email verification notification to the current user.
     */
    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        $user->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }

    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        return Auth::user() instanceof MustVerifyEmail && ! Auth::user()->hasVerifiedEmail();
    }

    #[Computed]
    public function showDeleteUser(): bool
    {
        return ! Auth::user() instanceof MustVerifyEmail
            || (Auth::user() instanceof MustVerifyEmail && Auth::user()->hasVerifiedEmail());
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Profile settings') }}</flux:heading>

    <x-pages::settings.layout :heading="__('Profile')" :subheading="__('Update your name and email address')">
        <form wire:submit="updateProfileInformation" class="my-6 w-full space-y-6">
            <flux:input wire:model="name" :label="__('Name')" type="text" required autofocus autocomplete="name" />

            <div>
                <flux:input wire:model="email" :label="__('Email')" type="email" required autocomplete="email" />

                @if ($this->hasUnverifiedEmail)
                    <div>
                        <flux:text class="mt-4">
                            {{ __('Your email address is unverified.') }}

                            <flux:link class="text-sm cursor-pointer" wire:click.prevent="resendVerificationNotification">
                                {{ __('Click here to re-send the verification email.') }}
                            </flux:link>
                        </flux:text>

                        @if (session('status') === 'verification-link-sent')
                            <flux:text class="mt-2 font-medium !dark:text-green-400 !text-green-600">
                                {{ __('A new verification link has been sent to your email address.') }}
                            </flux:text>
                        @endif
                    </div>
                @endif
            </div>

            <div class="flex flex-col gap-2">
                <flux:input wire:model="telegram_id" :label="__('Telegram ID')" inputmode="numeric" placeholder="123456789" data-test="profile-telegram-id" />
                @php($telegramBot = app(\App\Services\TelegramBot::class))
                <flux:text class="text-sm" data-test="profile-telegram-bot">
                    @if ($telegramBot->url())
                        {{ __('Our Telegram bot:') }}
                        <flux:link :href="$telegramBot->url()" target="_blank" rel="noopener">{{ '@'.$telegramBot->username() }}</flux:link>.
                        {{ __('Open it and press Start: the bot replies with your Telegram ID and can then send you login codes.') }}
                    @endif
                    @unless ($telegramBot->isConfigured())
                        <span class="block text-zinc-500">{{ __('The bot is not active yet: codes by Telegram become available after the administrator adds the bot token.') }}</span>
                    @endunless
                </flux:text>
            </div>

            <flux:select wire:model="locale" :label="__('Interface language')" data-test="profile-locale">
                @foreach (Locale::cases() as $option)
                    <flux:select.option :value="$option->value">{{ $option->nativeName() }}</flux:select.option>
                @endforeach
            </flux:select>

            <div class="flex items-center gap-4">
                <div class="flex items-center justify-end">
                    <flux:button variant="primary" type="submit" class="w-full" data-test="update-profile-button">
                        {{ __('Save') }}
                    </flux:button>
                </div>

            </div>
        </form>

        @if ($this->showDeleteUser)
            <livewire:pages::settings.delete-user-form />
        @endif
    </x-pages::settings.layout>
</section>
