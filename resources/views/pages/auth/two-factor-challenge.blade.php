@php
    $challengedUser = \App\Models\User::find(session('login.id'));
    $methods = $challengedUser?->twoFactorMethods() ?: [\App\Enums\TwoFactorMethod::App];
    $activeMethod = \App\Enums\TwoFactorMethod::tryFrom((string) session('two_factor_method')) ?? $methods[0];
    $activeMethod = in_array($activeMethod, $methods, true) ? $activeMethod : $methods[0];
    $codeSent = (bool) session('two_factor_code_sent');
    $maskedEmail = $challengedUser ? preg_replace('/(?<=^.).*(?=@)/u', '***', $challengedUser->email) : '';
@endphp

<x-layouts::auth :title="__('Two-factor authentication')">
    <div class="flex flex-col gap-6" x-data="{ method: @js($activeMethod->value) }" data-test="two-factor-challenge">
        @if (count($methods) > 1)
            <div class="flex flex-col gap-2">
                <flux:text class="text-center text-sm">{{ __('Choose how to confirm your login') }}</flux:text>
                <div class="grid gap-2" style="grid-template-columns: repeat({{ count($methods) }}, minmax(0, 1fr));">
                    @foreach ($methods as $option)
                        <button type="button" @click="method = @js($option->value)" data-test="two-factor-method-{{ $option->value }}"
                                class="rounded-lg border px-2 py-2 text-sm font-medium transition"
                                :class="method === @js($option->value) ? 'border-zinc-800 bg-zinc-50 dark:border-white dark:bg-zinc-800' : 'border-zinc-200 text-zinc-500 dark:border-zinc-700'">
                            {{ $option->label() }}
                        </button>
                    @endforeach
                </div>
            </div>
        @endif

        @if (in_array(\App\Enums\TwoFactorMethod::App, $methods, true))
            <div
                class="relative w-full h-auto"
                x-show="method === 'app'"
                x-cloak
                x-data="{
                    showRecoveryInput: @js($errors->has('recovery_code')),
                    code: '',
                    recovery_code: '',
                    focusOtp() {
                        this.$nextTick(() => this.$refs.otp?.querySelector('input')?.focus());
                    },
                    init() {
                        if (! this.showRecoveryInput) {
                            this.focusOtp();
                        }
                    },
                    toggleInput() {
                        this.showRecoveryInput = !this.showRecoveryInput;

                        this.code = '';
                        this.recovery_code = '';

                        $nextTick(() => {
                            this.showRecoveryInput
                                ? this.$refs.recovery_code?.focus()
                                : this.focusOtp();
                        });
                    },
                }"
            >
                <div x-show="!showRecoveryInput">
                    <x-auth-header
                        :title="__('Authentication code')"
                        :description="__('Enter the authentication code provided by your authenticator application.')"
                    />
                </div>

                <div x-show="showRecoveryInput">
                    <x-auth-header
                        :title="__('Recovery code')"
                        :description="__('Please confirm access to your account by entering one of your emergency recovery codes.')"
                    />
                </div>

                <form method="POST" action="{{ route('two-factor.login.store') }}">
                    @csrf

                    <div class="space-y-5 text-center">
                        <div x-show="!showRecoveryInput">
                            <div class="flex items-center justify-center my-5" x-ref="otp">
                                <flux:otp
                                    x-model="code"
                                    length="6"
                                    name="code"
                                    label="OTP Code"
                                    label:sr-only
                                    class="mx-auto"
                                 />
                            </div>

                            @error('code')
                                <flux:text color="red">{{ $message }}</flux:text>
                            @enderror
                        </div>

                        <div x-show="showRecoveryInput">
                            <div class="my-5">
                                <flux:input
                                    type="text"
                                    name="recovery_code"
                                    x-ref="recovery_code"
                                    x-bind:required="showRecoveryInput"
                                    autocomplete="one-time-code"
                                    x-model="recovery_code"
                                />
                            </div>

                            @error('recovery_code')
                                <flux:text color="red">
                                    {{ $message }}
                                </flux:text>
                            @enderror
                        </div>

                        <flux:button
                            variant="primary"
                            type="submit"
                            class="w-full"
                        >
                            {{ __('Continue') }}
                        </flux:button>
                    </div>

                    <div class="mt-5 space-x-0.5 text-sm leading-5 text-center">
                        <span class="opacity-50">{{ __('or you can') }}</span>
                        <div class="inline font-medium underline cursor-pointer opacity-80">
                            <span x-show="!showRecoveryInput" @click="toggleInput()">{{ __('login using a recovery code') }}</span>
                            <span x-show="showRecoveryInput" @click="toggleInput()">{{ __('login using an authentication code') }}</span>
                        </div>
                    </div>
                </form>
            </div>
        @endif

        @foreach (array_filter($methods, fn ($m) => $m->sendsCode()) as $option)
            @php($sentHere = $codeSent && $activeMethod === $option)
            <div x-show="method === @js($option->value)" x-cloak class="flex flex-col gap-5" data-test="two-factor-panel-{{ $option->value }}">
                <x-auth-header
                    :title="$option === \App\Enums\TwoFactorMethod::Email ? __('Code by email') : __('Code on Telegram')"
                    :description="$option === \App\Enums\TwoFactorMethod::Email
                        ? __('We will send a 6-digit code to :email.', ['email' => $maskedEmail])
                        : __('Our Telegram bot will send you a 6-digit code.')"
                />

                @if ($sentHere)
                    <flux:callout icon="paper-airplane" color="green" data-test="two-factor-code-sent">
                        <flux:callout.text>{{ __('The code was sent. It expires in :minutes minutes.', ['minutes' => \App\Services\TwoFactorCodes::TTL_MINUTES]) }}</flux:callout.text>
                    </flux:callout>

                    <form method="POST" action="{{ route('two-factor.code.verify') }}" class="flex flex-col gap-4 text-center">
                        @csrf
                        <input type="hidden" name="method" value="{{ $option->value }}" />
                        <div class="flex items-center justify-center">
                            <flux:otp length="6" name="otp" label="{{ __('Verification code') }}" label:sr-only class="mx-auto" data-test="two-factor-otp" />
                        </div>
                        @error('otp')
                            <flux:text color="red">{{ $message }}</flux:text>
                        @enderror
                        <flux:button variant="primary" type="submit" class="w-full" data-test="two-factor-verify">{{ __('Continue') }}</flux:button>
                    </form>
                @elseif ($activeMethod === $option)
                    @error('otp')
                        <flux:text color="red" class="text-center">{{ $message }}</flux:text>
                    @enderror
                @endif

                <form method="POST" action="{{ route('two-factor.code.send') }}">
                    @csrf
                    <input type="hidden" name="method" value="{{ $option->value }}" />
                    <flux:button type="submit" :variant="$sentHere ? 'ghost' : 'primary'" class="w-full" icon="paper-airplane" data-test="two-factor-send-{{ $option->value }}">
                        {{ $sentHere ? __('Send a new code') : __('Send code') }}
                    </flux:button>
                </form>
            </div>
        @endforeach
    </div>
</x-layouts::auth>
