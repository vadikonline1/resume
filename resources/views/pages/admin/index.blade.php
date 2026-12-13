<?php

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Administration')] class extends Component {
    /**
     * @return array<string, int>
     */
    #[Computed]
    public function stats(): array
    {
        return [
            'users' => User::count(),
            'persons' => User::where('role', UserRole::Person)->count(),
            'company_accounts' => User::where('role', UserRole::Company)->count(),
            'admins' => User::where('role', UserRole::Admin)->count(),
            'suspended' => User::whereNotNull('suspended_at')->count(),
            'companies' => Company::count(),
            'verified' => Company::whereNotNull('verified_at')->count(),
            'pending' => Company::whereNull('verified_at')->count(),
        ];
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function latestUsers(): Collection
    {
        return User::latest()->limit(5)->get();
    }

    /**
     * @return Collection<int, Company>
     */
    #[Computed]
    public function pendingCompanies(): Collection
    {
        return Company::whereNull('verified_at')->withCount('members')->latest()->limit(5)->get();
    }
}; ?>

<section class="flex w-full flex-col gap-8">
    <div>
        <flux:heading size="xl" level="1">{{ __('Administration') }}</flux:heading>
        <flux:subheading>{{ __('Overview of accounts and companies on the platform.') }}</flux:subheading>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4" data-test="admin-stats">
        @foreach ([
            ['label' => __('Users'), 'value' => $this->stats['users'], 'href' => route('admin.users')],
            ['label' => __('Candidates'), 'value' => $this->stats['persons'], 'href' => route('admin.users', ['role' => 'person'])],
            ['label' => __('Company accounts'), 'value' => $this->stats['company_accounts'], 'href' => route('admin.users', ['role' => 'company'])],
            ['label' => __('Administrators'), 'value' => $this->stats['admins'], 'href' => route('admin.users', ['role' => 'admin'])],
            ['label' => __('Suspended accounts'), 'value' => $this->stats['suspended'], 'href' => route('admin.users', ['status' => 'suspended'])],
            ['label' => __('Companies'), 'value' => $this->stats['companies'], 'href' => route('admin.companies')],
            ['label' => __('Verified companies'), 'value' => $this->stats['verified'], 'href' => route('admin.companies', ['status' => 'verified'])],
            ['label' => __('Pending verification'), 'value' => $this->stats['pending'], 'href' => route('admin.companies', ['status' => 'pending'])],
        ] as $stat)
            <a href="{{ $stat['href'] }}" wire:navigate class="rounded-xl border border-zinc-200 p-5 transition hover:border-zinc-400 dark:border-zinc-700 dark:hover:border-zinc-500">
                <flux:text>{{ $stat['label'] }}</flux:text>
                <div class="mt-1 text-2xl font-semibold">{{ $stat['value'] }}</div>
            </a>
        @endforeach
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <div class="flex flex-col gap-3">
            <div class="flex items-center justify-between">
                <flux:heading>{{ __('Latest users') }}</flux:heading>
                <flux:link :href="route('admin.users')" wire:navigate class="text-sm">{{ __('View all') }}</flux:link>
            </div>
            <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @foreach ($this->latestUsers as $user)
                    <div class="flex items-center justify-between gap-2 px-4 py-3 text-sm">
                        <div class="min-w-0">
                            <div class="truncate font-medium">{{ $user->name }}</div>
                            <div class="truncate text-zinc-500">{{ $user->email }}</div>
                        </div>
                        <flux:badge size="sm">{{ $user->role->label() }}</flux:badge>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="flex flex-col gap-3">
            <div class="flex items-center justify-between">
                <flux:heading>{{ __('Companies awaiting verification') }}</flux:heading>
                <flux:link :href="route('admin.companies', ['status' => 'pending'])" wire:navigate class="text-sm">{{ __('View all') }}</flux:link>
            </div>
            <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
                @forelse ($this->pendingCompanies as $company)
                    <a href="{{ route('admin.companies.show', $company) }}" wire:navigate class="flex items-center justify-between gap-2 px-4 py-3 text-sm hover:bg-zinc-50 dark:hover:bg-zinc-800">
                        <span class="truncate font-medium">{{ $company->name }}</span>
                        <span class="text-zinc-500">{{ trans_choice(':count member|:count members', $company->members_count) }}</span>
                    </a>
                @empty
                    <div class="px-4 py-3 text-sm text-zinc-500">{{ __('No companies are waiting for verification.') }}</div>
                @endforelse
            </div>
        </div>
    </div>
</section>
