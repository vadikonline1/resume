<?php

use App\Livewire\Forms\CompanyForm;
use App\Models\Company;
use Flux\Flux;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Company')] class extends Component {
    public Company $company;

    public CompanyForm $form;

    public function mount(Company $company): void
    {
        $this->authorize('view', $company);
        $this->company = $company;
        $this->form->fillFrom($company);
    }

    public function save(): void
    {
        $this->authorize('update', $this->company);
        $this->company->update($this->form->payload());

        Flux::toast(variant: 'success', text: __('Company profile saved.'));
    }

    public function toggleVerification(): void
    {
        $this->authorize('verify', $this->company);

        $this->company->verified_at = $this->company->isVerified() ? null : now();
        $this->company->save();

        Flux::toast(variant: 'success', text: $this->company->isVerified()
            ? __(':company is now verified.', ['company' => $this->company->name])
            : __('Verification removed for :company.', ['company' => $this->company->name]));
    }

    public function delete(): void
    {
        $this->authorize('delete', $this->company);

        $name = $this->company->name;
        $this->company->delete();

        Flux::toast(text: __(':company was deleted.', ['company' => $name]));

        $this->redirectRoute('admin.companies', navigate: true);
    }
}; ?>

<section class="flex w-full max-w-4xl flex-col gap-8">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <flux:link :href="route('admin.companies')" wire:navigate class="text-sm">← {{ __('Companies') }}</flux:link>
            <flux:heading size="xl" level="1" class="mt-1">{{ $company->name }}</flux:heading>
            <flux:subheading>{{ __('Created :date', ['date' => $company->created_at?->isoFormat('LL')]) }}</flux:subheading>
        </div>
        <div class="flex gap-2">
            <flux:button :variant="$company->isVerified() ? 'ghost' : 'primary'" icon="check-badge" wire:click="toggleVerification" data-test="company-toggle-verification">
                {{ $company->isVerified() ? __('Remove verification') : __('Verify') }}
            </flux:button>
            <flux:button variant="danger" icon="trash" wire:click="delete" wire:confirm="{{ __('Delete :company? Members keep their accounts.', ['company' => $company->name]) }}" data-test="company-delete">
                {{ __('Delete') }}
            </flux:button>
        </div>
    </div>

    <div class="flex flex-col gap-3">
        <flux:heading>{{ __('Members') }}</flux:heading>
        <div class="divide-y divide-zinc-200 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700" data-test="admin-company-members">
            @forelse ($company->members()->orderBy('name')->get() as $member)
                <div class="flex items-center justify-between gap-2 px-4 py-3 text-sm">
                    <div>
                        <div class="font-medium">{{ $member->name }}</div>
                        <div class="text-zinc-500">{{ $member->email }}</div>
                    </div>
                    <flux:badge size="sm">{{ \App\Enums\CompanyRole::from($member->pivot->role)->label() }}</flux:badge>
                </div>
            @empty
                <div class="px-4 py-3 text-sm text-zinc-500">{{ __('This company has no members.') }}</div>
            @endforelse
        </div>
    </div>

    <form wire:submit="save" class="flex flex-col gap-6">
        <flux:heading>{{ __('Company profile') }}</flux:heading>
        <div class="grid gap-4 sm:grid-cols-2">
            <flux:input wire:model="form.name" :label="__('Company name')" required />
            <flux:input wire:model="form.legal_name" :label="__('Legal name')" />
            <flux:input wire:model="form.tax_id" :label="__('Tax ID')" />
            <flux:select wire:model="form.size" :label="__('Company size')">
                <flux:select.option value="">{{ __('Not specified') }}</flux:select.option>
                @foreach (\App\Enums\CompanySize::cases() as $size)
                    <flux:select.option :value="$size->value">{{ $size->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input wire:model="form.industry" :label="__('Industry')" />
            <flux:input wire:model="form.website" :label="__('Website')" type="url" />
            <flux:input wire:model="form.email" :label="__('Contact email')" type="email" />
            <flux:input wire:model="form.phone" :label="__('Phone')" type="tel" />
            <flux:input wire:model="form.country" :label="__('Country')" />
            <flux:input wire:model="form.city" :label="__('City')" />
        </div>
        <flux:textarea wire:model="form.description" :label="__('About the company')" rows="5" />
        <div>
            <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
        </div>
    </form>
</section>
