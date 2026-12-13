<?php

use App\Actions\Companies\AcceptCompanyInvitation;
use App\Models\CompanyInvitation;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::auth')] #[Title('Company invitation')] class extends Component {
    #[Locked]
    public string $token = '';

    public ?CompanyInvitation $invitation = null;

    public function mount(string $token): void
    {
        $this->token = $token;
        $this->invitation = CompanyInvitation::findByPlainToken($token)?->load('company', 'inviter');

        // După login, Fortify revine aici.
        if (! Auth::check()) {
            session()->put('url.intended', route('invitations.show', $token));
        }
    }

    public function accept(AcceptCompanyInvitation $action): void
    {
        abort_unless(Auth::check() && $this->invitation, 403);

        $action->handle(Auth::user(), $this->invitation);

        Flux::toast(variant: 'success', text: __('Welcome to :company!', ['company' => $this->invitation->company->name]));

        $this->redirectRoute('dashboard', navigate: true);
    }

    public function decline(): void
    {
        abort_unless(Auth::check() && $this->invitation && strcasecmp($this->invitation->email, Auth::user()->email) === 0, 403);

        $this->invitation->delete();

        $this->redirectRoute('dashboard', navigate: true);
    }
}; ?>

<div class="flex flex-col gap-6" data-test="invitation-page">
    @if (! $invitation || $invitation->isExpired())
        <x-auth-header :title="__('Invitation not available')" :description="__('This invitation does not exist, was cancelled or has expired. Ask the company to send a new one.')" />
    @else
        <x-auth-header
            :title="__('Join :company', ['company' => $invitation->company->name])"
            :description="__(':name invited :email to join the company as :role.', ['name' => $invitation->inviter?->name ?? __('The company'), 'email' => $invitation->email, 'role' => $invitation->role->label()])"
        />

        @error('invitation')
            <flux:callout variant="danger" icon="x-circle"><flux:callout.text>{{ $message }}</flux:callout.text></flux:callout>
        @enderror

        @auth
            @if (strcasecmp($invitation->email, auth()->user()->email) !== 0)
                <flux:callout icon="exclamation-triangle" color="amber">
                    <flux:callout.text>{{ __('You are logged in as :email. Log in with the invited address to accept.', ['email' => auth()->user()->email]) }}</flux:callout.text>
                </flux:callout>
            @else
                @if (auth()->user()->isPerson())
                    <flux:callout icon="information-circle">
                        <flux:callout.text>{{ __('After accepting, your account becomes a company account.') }}</flux:callout.text>
                    </flux:callout>
                @endif
                <div class="flex gap-2">
                    <flux:button variant="primary" class="flex-1" wire:click="accept" data-test="invitation-accept">{{ __('Accept invitation') }}</flux:button>
                    <flux:button variant="ghost" wire:click="decline" data-test="invitation-decline">{{ __('Decline') }}</flux:button>
                </div>
            @endif
        @else
            <div class="flex flex-col gap-2">
                <flux:button variant="primary" :href="route('register', ['invitation' => $token])" data-test="invitation-register">{{ __('Create an account') }}</flux:button>
                <flux:button variant="ghost" :href="route('login')" data-test="invitation-login">{{ __('I already have an account') }}</flux:button>
            </div>
        @endauth
    @endif
</div>
