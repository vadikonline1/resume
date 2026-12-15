@php
    $invitationToken = (string) request('invitation', old('invitation', ''));
    $invitation = $invitationToken !== '' ? \App\Models\CompanyInvitation::findByPlainToken($invitationToken) : null;
    $invitation = $invitation && ! $invitation->isExpired() ? $invitation : null;
    $accountType = old('account_type', request('type') === 'company' ? 'company' : 'person');
@endphp

<x-layouts::auth :title="__('Register')">
    <div class="flex flex-col gap-6" x-data="{ type: @js($accountType) }">
        <x-auth-header :title="__('Create an account')" :description="__('Enter your details below to create your account')" />

        <!-- Session Status -->
        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('register.store') }}" class="flex flex-col gap-6"
              x-data="passwordForm(@js(\App\Support\PasswordRequirements::all()))"
              x-effect="type; check()" @input="check()" @change="check()">
            @csrf

            @if ($invitation)
                <input type="hidden" name="invitation" value="{{ $invitationToken }}" />
                <flux:callout icon="building-office-2" data-test="register-invitation">
                    <flux:callout.text>
                        {{ __('You were invited to join :company. Your account will be a company account.', ['company' => $invitation->company->name]) }}
                    </flux:callout.text>
                </flux:callout>
            @else
                <!-- Account type -->
                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-2 text-sm font-medium text-zinc-800 dark:text-white">{{ __('Account type') }}</legend>
                    <div class="grid grid-cols-2 gap-3">
                        @foreach (\App\Enums\UserRole::registrable() as $role)
                            <label
                                class="flex cursor-pointer flex-col gap-1 rounded-lg border p-3 text-sm transition"
                                :class="type === @js($role->value) ? 'border-zinc-800 bg-zinc-50 dark:border-white dark:bg-zinc-800' : 'border-zinc-200 dark:border-zinc-700'"
                            >
                                <span class="flex items-center gap-2 font-medium text-zinc-900 dark:text-white">
                                    <input type="radio" name="account_type" value="{{ $role->value }}" x-model="type" class="accent-zinc-800" data-test="account-type-{{ $role->value }}" @checked($accountType === $role->value) />
                                    {{ $role === \App\Enums\UserRole::Person ? __('Candidate') : __('Company') }}
                                </span>
                                <span class="text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ $role === \App\Enums\UserRole::Person ? __('I want to build and send my CV.') : __('I want to publish jobs and manage a team.') }}
                                </span>
                            </label>
                        @endforeach
                    </div>
                    @error('account_type')
                        <flux:text class="text-sm !text-red-500">{{ $message }}</flux:text>
                    @enderror
                </fieldset>

                <!-- Company name -->
                <div x-show="type === 'company'" x-cloak>
                    <flux:input
                        name="company_name"
                        :label="__('Company name')"
                        :value="old('company_name')"
                        type="text"
                        autocomplete="organization"
                        x-bind:required="type === 'company'"
                        :placeholder="__('e.g. Acme SRL')"
                        data-test="company-name-input"
                    />
                </div>
            @endif

            <!-- Name -->
            <flux:input
                name="name"
                :label="__('Name')"
                :value="old('name')"
                type="text"
                required
                autofocus
                autocomplete="name"
                :placeholder="__('Full name')"
            />

            <!-- Email Address -->
            <flux:input
                name="email"
                :label="__('Email address')"
                :value="old('email', $invitation?->email)"
                type="email"
                required
                autocomplete="email"
                placeholder="email@example.com"
            />

            <!-- Password -->
            <flux:input
                name="password"
                x-model="password"
                :label="__('Password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <x-password-requirements />

            <!-- Confirm Password -->
            <flux:input
                name="password_confirmation"
                x-model="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Confirm password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                viewable
            />

            <x-password-match />

            <x-captcha />

            <div class="flex items-center justify-end">
                <flux:button type="submit" variant="primary" class="w-full" data-test="register-user-button" x-bind:disabled="! canSubmit" :loading="false">
                    {{ __('Create account') }}
                </flux:button>
            </div>
        </form>

        <div class="space-x-1 rtl:space-x-reverse text-center text-sm text-zinc-600 dark:text-zinc-400">
            <span>{{ __('Already have an account?') }}</span>
            <flux:link :href="route('login')" wire:navigate>{{ __('Log in') }}</flux:link>
        </div>
    </div>
</x-layouts::auth>
