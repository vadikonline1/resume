<?php

use App\Actions\Companies\InviteCompanyMember;
use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\User;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Members')] class extends Component {
    public string $email = '';

    public string $role = 'member';

    public function mount(): void
    {
        if (! $this->company) {
            $this->redirectRoute('company.profile', navigate: true);

            return;
        }

        $this->authorize('view', $this->company);
    }

    #[Computed]
    public function company(): ?Company
    {
        return Auth::user()->company();
    }

    #[Computed]
    public function canManage(): bool
    {
        return $this->company !== null && Auth::user()->can('manageMembers', $this->company);
    }

    /**
     * @return Collection<int, User>
     */
    #[Computed]
    public function members(): Collection
    {
        return $this->company->members()->orderBy('name')->get();
    }

    /**
     * @return Collection<int, CompanyInvitation>
     */
    #[Computed]
    public function invitations(): Collection
    {
        return $this->company->invitations()->latest()->get();
    }

    public function invite(InviteCompanyMember $action): void
    {
        $this->authorize('manageMembers', $this->company);

        $this->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', 'in:owner,member'],
        ], [], ['email' => __('email'), 'role' => __('role')]);

        $action->handle($this->company, Auth::user(), $this->email, CompanyRole::from($this->role));

        $this->reset('email', 'role');
        unset($this->invitations);

        Flux::toast(variant: 'success', text: __('Invitation sent.'));
    }

    public function cancelInvitation(int $invitationId): void
    {
        $this->authorize('manageMembers', $this->company);

        $this->company->invitations()->whereKey($invitationId)->delete();
        unset($this->invitations);

        Flux::toast(text: __('Invitation cancelled.'));
    }

    public function changeRole(int $userId, string $role): void
    {
        $this->authorize('manageMembers', $this->company);
        $role = CompanyRole::from($role);

        if ($role === CompanyRole::Member && $this->ownerCount() === 1 && $this->isOwner($userId)) {
            Flux::toast(variant: 'danger', text: __('The company must have at least one owner.'));

            return;
        }

        $this->company->members()->updateExistingPivot($userId, ['role' => $role->value]);
        $this->refreshMembership();

        Flux::toast(variant: 'success', text: __('Role updated.'));
    }

    public function removeMember(int $userId): void
    {
        $this->authorize('manageMembers', $this->company);

        if ($userId === Auth::id()) {
            Flux::toast(variant: 'danger', text: __('Use “Leave company” to remove yourself.'));

            return;
        }

        $this->company->members()->detach($userId);
        $this->refreshMembership();

        Flux::toast(text: __('Member removed.'));
    }

    public function leave(): void
    {
        $user = Auth::user();

        if ($user->ownsCompany($this->company) && $this->ownerCount() === 1) {
            Flux::toast(variant: 'danger', text: __('You are the only owner. Make another member an owner first.'));

            return;
        }

        $this->company->members()->detach($user->id);
        $user->unsetRelation('companies');

        $this->redirectRoute('dashboard', navigate: true);
    }

    private function ownerCount(): int
    {
        return $this->company->owners()->count();
    }

    private function isOwner(int $userId): bool
    {
        return $this->company->owners()->whereKey($userId)->exists();
    }

    private function refreshMembership(): void
    {
        Auth::user()->unsetRelation('companies');
        unset($this->members, $this->company, $this->canManage);
    }
}; ?>

<section class="flex w-full max-w-4xl flex-col gap-8">
    <div>
        <flux:heading size="xl" level="1">{{ __('Members') }}</flux:heading>
        <flux:subheading>{{ __('People who manage :company on the platform.', ['company' => $this->company?->name]) }}</flux:subheading>
    </div>

    @if ($this->company)
        <flux:table data-test="members-table">
            <flux:table.columns>
                <flux:table.column>{{ __('Name') }}</flux:table.column>
                <flux:table.column>{{ __('Email') }}</flux:table.column>
                <flux:table.column>{{ __('Role') }}</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach ($this->members as $member)
                    @php($memberRole = \App\Enums\CompanyRole::from($member->pivot->role))
                    <flux:table.row :key="$member->id">
                        <flux:table.cell variant="strong">
                            {{ $member->name }}
                            @if ($member->id === auth()->id())
                                <span class="text-xs text-zinc-500">({{ __('you') }})</span>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>{{ $member->email }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="$memberRole === \App\Enums\CompanyRole::Owner ? 'blue' : 'zinc'">{{ $memberRole->label() }}</flux:badge>
                        </flux:table.cell>
                        <flux:table.cell align="end">
                            @if ($this->canManage && $member->id !== auth()->id())
                                <flux:dropdown align="end">
                                    <flux:button size="sm" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Actions')" />
                                    <flux:menu>
                                        @if ($memberRole === \App\Enums\CompanyRole::Owner)
                                            <flux:menu.item wire:click="changeRole({{ $member->id }}, 'member')">{{ __('Make member') }}</flux:menu.item>
                                        @else
                                            <flux:menu.item wire:click="changeRole({{ $member->id }}, 'owner')">{{ __('Make owner') }}</flux:menu.item>
                                        @endif
                                        <flux:menu.item variant="danger" icon="trash" wire:click="removeMember({{ $member->id }})" wire:confirm="{{ __('Remove this member from the company?') }}">{{ __('Remove') }}</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>

        @if ($this->canManage)
            <div class="flex flex-col gap-4 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <div>
                    <flux:heading>{{ __('Invite a member') }}</flux:heading>
                    <flux:text>{{ __('We will send an email with a link valid for :days days.', ['days' => \App\Models\CompanyInvitation::VALID_DAYS]) }}</flux:text>
                </div>
                <form wire:submit="invite" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                    <flux:input wire:model="email" type="email" :label="__('Email address')" class="flex-1" required data-test="invite-email" />
                    <flux:select wire:model="role" :label="__('Role')" class="sm:w-40">
                        <flux:select.option value="member">{{ __('Member') }}</flux:select.option>
                        <flux:select.option value="owner">{{ __('Owner') }}</flux:select.option>
                    </flux:select>
                    <flux:button type="submit" variant="primary" icon="paper-airplane" data-test="invite-submit">{{ __('Send invitation') }}</flux:button>
                </form>

                @if ($this->invitations->isNotEmpty())
                    <div class="flex flex-col gap-2" data-test="invitations-list">
                        <flux:heading size="sm">{{ __('Pending invitations') }}</flux:heading>
                        @foreach ($this->invitations as $invitation)
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg bg-zinc-50 px-3 py-2 text-sm dark:bg-zinc-800" wire:key="invitation-{{ $invitation->id }}">
                                <span>
                                    {{ $invitation->email }} · {{ $invitation->role->label() }}
                                    <span class="text-zinc-500">
                                        · {{ $invitation->isExpired() ? __('expired') : __('expires :date', ['date' => $invitation->expires_at->isoFormat('LL')]) }}
                                    </span>
                                </span>
                                <flux:button size="xs" variant="ghost" wire:click="cancelInvitation({{ $invitation->id }})">{{ __('Cancel') }}</flux:button>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        <div>
            <flux:button variant="ghost" size="sm" icon="arrow-left-start-on-rectangle" wire:click="leave" wire:confirm="{{ __('Leave this company?') }}" data-test="leave-company">
                {{ __('Leave company') }}
            </flux:button>
        </div>
    @endif
</section>
