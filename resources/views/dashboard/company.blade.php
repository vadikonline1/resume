<div class="flex flex-col gap-4" data-test="dashboard-company">
    @if ($company)
        <div class="flex flex-wrap items-start justify-between gap-4 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <div class="flex flex-col gap-1">
                <div class="flex items-center gap-2">
                    <flux:heading size="lg">{{ $company->name }}</flux:heading>
                    @if ($company->isVerified())
                        <flux:badge color="green" size="sm" icon="check-badge">{{ __('Verified') }}</flux:badge>
                    @else
                        <flux:badge color="amber" size="sm">{{ __('Pending verification') }}</flux:badge>
                    @endif
                </div>
                <flux:text>{{ collect([$company->city, $company->country])->filter()->implode(', ') ?: __('Location not set') }}</flux:text>
                <flux:text class="text-xs">{{ __('Your role: :role', ['role' => auth()->user()->companyRole()?->label()]) }}</flux:text>
            </div>
            <div class="flex gap-2">
                <flux:button size="sm" icon="pencil-square" :href="route('company.profile')" wire:navigate>{{ __('Company profile') }}</flux:button>
                <flux:button size="sm" icon="users" :href="route('company.members')" wire:navigate>{{ __('Members') }}</flux:button>
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-3">
            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:text>{{ __('Members') }}</flux:text>
                <div class="mt-1 text-2xl font-semibold" data-test="company-members-count">{{ $company->members()->count() }}</div>
            </div>
            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:text>{{ __('Pending invitations') }}</flux:text>
                <div class="mt-1 text-2xl font-semibold">{{ $company->invitations()->count() }}</div>
            </div>
            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:text>{{ __('Job openings') }}</flux:text>
                <div class="mt-1 text-2xl font-semibold">0</div>
                <flux:badge size="sm" class="mt-2">{{ __('Coming soon') }}</flux:badge>
            </div>
        </div>

        @if (! $company->isVerified())
            <flux:callout icon="information-circle" color="amber">
                <flux:callout.text>{{ __('An administrator will verify your company. Complete the profile (legal name, tax ID, website) to speed things up.') }}</flux:callout.text>
            </flux:callout>
        @endif
    @else
        <flux:callout icon="building-office-2">
            <flux:callout.heading>{{ __('Create your company profile') }}</flux:callout.heading>
            <flux:callout.text>{{ __('Your account is a company account, but it is not linked to a company yet.') }}</flux:callout.text>
            <x-slot name="actions">
                <flux:button size="sm" variant="primary" :href="route('company.profile')" wire:navigate data-test="dashboard-create-company">{{ __('Create company profile') }}</flux:button>
            </x-slot>
        </flux:callout>
    @endif
</div>
