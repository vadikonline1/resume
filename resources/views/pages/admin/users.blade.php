<?php

use App\Enums\UserRole;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Users')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $role = '';

    #[Url(except: '')]
    public string $status = '';

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'role', 'status'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function users(): LengthAwarePaginator
    {
        return User::query()
            ->with('companies')
            ->when($this->search !== '', function ($query) {
                $term = '%'.mb_strtolower(trim($this->search)).'%';
                $query->where(fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', [$term])->orWhereRaw('LOWER(email) LIKE ?', [$term]));
            })
            ->when(UserRole::tryFrom($this->role), fn ($query, UserRole $role) => $query->where('role', $role))
            ->when($this->status === 'suspended', fn ($query) => $query->whereNotNull('suspended_at'))
            ->when($this->status === 'active', fn ($query) => $query->whereNull('suspended_at'))
            ->when($this->status === 'unverified', fn ($query) => $query->whereNull('email_verified_at'))
            ->latest()
            ->paginate(20);
    }

    public function changeRole(int $userId, string $role): void
    {
        $target = User::findOrFail($userId);
        $this->authorize('changeRole', $target);

        $target->role = UserRole::from($role);
        $target->save();

        Flux::toast(variant: 'success', text: __('Role of :name changed to :role.', ['name' => $target->name, 'role' => $target->role->label()]));
    }

    /**
     * Administratorul confirmă manual adresa de email (de ex. dacă utilizatorul nu primește linkul).
     */
    public function verifyEmail(int $userId): void
    {
        $target = User::findOrFail($userId);
        $this->authorize('changeRole', $target);

        if (! $target->hasVerifiedEmail()) {
            $target->forceFill(['email_verified_at' => now()])->save();
        }

        Flux::toast(variant: 'success', text: __('Email of :name confirmed manually.', ['name' => $target->name]));
    }

    /**
     * Dezactivează toate metodele 2FA ale utilizatorului (de ex. dacă și-a pierdut telefonul).
     */
    public function resetTwoFactor(int $userId): void
    {
        $target = User::findOrFail($userId);
        $this->authorize('changeRole', $target);

        $target->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_email_enabled_at' => null,
            'two_factor_telegram_enabled_at' => null,
        ])->save();

        Flux::toast(variant: 'success', text: __('Two-factor authentication was reset for :name.', ['name' => $target->name]));
    }

    public function toggleSuspension(int $userId): void
    {
        $target = User::findOrFail($userId);
        $this->authorize('suspend', $target);

        $target->suspended_at = $target->isSuspended() ? null : now();
        $target->save();

        Flux::toast(text: $target->isSuspended()
            ? __(':name was suspended.', ['name' => $target->name])
            : __(':name was reactivated.', ['name' => $target->name]));
    }
}; ?>

<section class="flex w-full flex-col gap-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('Users') }}</flux:heading>
        <flux:subheading>{{ __('Manage roles and access for all accounts.') }}</flux:subheading>
    </div>

    <div class="flex flex-col gap-3 sm:flex-row">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search by name or email')" class="sm:max-w-xs" data-test="users-search" />
        <flux:select wire:model.live="role" class="sm:max-w-44" data-test="users-role-filter">
            <flux:select.option value="">{{ __('All roles') }}</flux:select.option>
            @foreach (UserRole::cases() as $option)
                <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="status" class="sm:max-w-44">
            <flux:select.option value="">{{ __('Any status') }}</flux:select.option>
            <flux:select.option value="active">{{ __('Active') }}</flux:select.option>
            <flux:select.option value="suspended">{{ __('Suspended') }}</flux:select.option>
            <flux:select.option value="unverified">{{ __('Email not verified') }}</flux:select.option>
        </flux:select>
    </div>

    <flux:table :paginate="$this->users" data-test="users-table">
        <flux:table.columns>
            <flux:table.column>{{ __('Name') }}</flux:table.column>
            <flux:table.column>{{ __('Role') }}</flux:table.column>
            <flux:table.column>{{ __('Company') }}</flux:table.column>
            <flux:table.column>{{ __('Status') }}</flux:table.column>
            <flux:table.column>{{ __('Registered') }}</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->users as $user)
                <flux:table.row :key="$user->id">
                    <flux:table.cell>
                        <div class="font-medium text-zinc-900 dark:text-white">{{ $user->name }}</div>
                        <div class="text-xs text-zinc-500">{{ $user->email }}</div>
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:badge size="sm" :color="match ($user->role) { UserRole::Admin => 'red', UserRole::Company => 'blue', default => 'zinc' }">{{ $user->role->label() }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>
                        @if ($company = $user->company())
                            <flux:link :href="route('admin.companies.show', $company)" wire:navigate>{{ $company->name }}</flux:link>
                        @else
                            <span class="text-zinc-400">—</span>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>
                        @if ($user->isSuspended())
                            <flux:badge size="sm" color="red">{{ __('Suspended') }}</flux:badge>
                        @elseif (! $user->hasVerifiedEmail())
                            <flux:badge size="sm" color="amber">{{ __('Email not verified') }}</flux:badge>
                        @else
                            <flux:badge size="sm" color="green">{{ __('Active') }}</flux:badge>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell class="whitespace-nowrap">{{ $user->created_at?->isoFormat('ll') }}</flux:table.cell>
                    <flux:table.cell align="end">
                        @can('changeRole', $user)
                            <flux:dropdown align="end">
                                <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Actions')" data-test="user-actions-{{ $user->id }}" />
                                <flux:menu>
                                    <flux:menu.group :heading="__('Change role')">
                                        @foreach (UserRole::cases() as $option)
                                            @if ($option !== $user->role)
                                                <flux:menu.item wire:click="changeRole({{ $user->id }}, '{{ $option->value }}')" wire:confirm="{{ __('Change the role of :name to :role?', ['name' => $user->name, 'role' => $option->label()]) }}">{{ $option->label() }}</flux:menu.item>
                                            @endif
                                        @endforeach
                                    </flux:menu.group>
                                    <flux:menu.separator />
                                    @if (! $user->hasVerifiedEmail())
                                        <flux:menu.item icon="check-badge" wire:click="verifyEmail({{ $user->id }})" data-test="user-verify-email-{{ $user->id }}">{{ __('Confirm email manually') }}</flux:menu.item>
                                    @endif
                                    @if ($user->requiresTwoFactor())
                                        <flux:menu.item icon="shield-exclamation" wire:click="resetTwoFactor({{ $user->id }})" wire:confirm="{{ __('Turn off two-factor authentication for :name?', ['name' => $user->name]) }}" data-test="user-reset-2fa-{{ $user->id }}">{{ __('Reset two-factor authentication') }}</flux:menu.item>
                                    @endif
                                    @if ($user->isSuspended())
                                        <flux:menu.item icon="lock-open" wire:click="toggleSuspension({{ $user->id }})">{{ __('Reactivate') }}</flux:menu.item>
                                    @else
                                        <flux:menu.item icon="no-symbol" variant="danger" wire:click="toggleSuspension({{ $user->id }})" wire:confirm="{{ __('Suspend :name? The account will be logged out.', ['name' => $user->name]) }}">{{ __('Suspend') }}</flux:menu.item>
                                    @endif
                                </flux:menu>
                            </flux:dropdown>
                        @endcan
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6" class="text-center text-zinc-500">{{ __('No users found.') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</section>
