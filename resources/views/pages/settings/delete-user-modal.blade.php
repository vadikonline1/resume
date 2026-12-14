<?php

use App\Actions\Account\DeleteAccount;
use App\Concerns\PasswordValidationRules;
use App\Livewire\Actions\Logout;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

new class extends Component {
    use PasswordValidationRules;

    public string $password = '';

    /**
     * Dezactivează contul și retrage CV-urile imediat; datele se șterg definitiv după perioada de grație.
     */
    public function deleteUser(Logout $logout, DeleteAccount $deleteAccount): void
    {
        $this->validate([
            'password' => $this->currentPasswordRules(),
        ]);

        /** @var \App\Models\User $user */
        $user = Auth::user();

        $deleteAccount($user);

        $logout();

        $this->redirect('/', navigate: true);
    }
}; ?>

<flux:modal name="confirm-user-deletion" :show="$errors->isNotEmpty()" focusable class="max-w-lg">
    <form method="POST" wire:submit="deleteUser" class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('Are you sure you want to delete your account?') }}</flux:heading>

            <flux:subheading>
                {{ __('Your account is deactivated and your CVs are hidden right away. All of your data is permanently deleted after :days days. You cannot sign in during that time. Download your data first on the Privacy page if you want a copy.', ['days' => config('gdpr.account_purge_after_days')]) }}
            </flux:subheading>
        </div>

        <flux:input wire:model="password" :label="__('Password')" type="password" viewable />

        <div class="flex justify-end space-x-2 rtl:space-x-reverse">
            <flux:modal.close>
                <flux:button variant="filled">{{ __('Cancel') }}</flux:button>
            </flux:modal.close>

            <flux:button variant="danger" type="submit" data-test="confirm-delete-user-button">
                {{ __('Delete account') }}
            </flux:button>
        </div>
    </form>
</flux:modal>
