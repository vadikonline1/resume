<?php

use App\Enums\CompanyRole;
use App\Enums\CompanySize;
use App\Livewire\Forms\CompanyForm;
use App\Models\Company;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Company profile')] class extends Component {
    public CompanyForm $form;

    public function mount(): void
    {
        if ($company = $this->company) {
            $this->authorize('view', $company);
            $this->form->fillFrom($company);
        } else {
            $this->authorize('create', Company::class);
        }
    }

    #[Computed]
    public function company(): ?Company
    {
        return Auth::user()->company();
    }

    #[Computed]
    public function canEdit(): bool
    {
        return $this->company
            ? Auth::user()->can('update', $this->company)
            : Auth::user()->can('create', Company::class);
    }

    public function save(): void
    {
        $user = Auth::user();
        $company = $this->company;

        if ($company) {
            $this->authorize('update', $company);
            $company->update($this->form->payload());

            Flux::toast(variant: 'success', text: __('Company profile saved.'));

            return;
        }

        $this->authorize('create', Company::class);
        $data = $this->form->payload();

        DB::transaction(function () use ($user, $data): void {
            $company = Company::create($data);
            $company->members()->attach($user, ['role' => CompanyRole::Owner->value]);
        });

        $user->unsetRelation('companies');
        unset($this->company);

        Flux::toast(variant: 'success', text: __('Company profile created.'));
    }
}; ?>

<section class="w-full max-w-3xl">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <flux:heading size="xl" level="1">{{ $this->company ? $this->company->name : __('Create company profile') }}</flux:heading>
            <flux:subheading>{{ __('Public details about your company, shown on your job openings.') }}</flux:subheading>
        </div>
        @if ($this->company)
            @if ($this->company->isVerified())
                <flux:badge color="green" icon="check-badge" data-test="company-verified">{{ __('Verified') }}</flux:badge>
            @else
                <flux:badge color="amber" data-test="company-pending">{{ __('Pending verification') }}</flux:badge>
            @endif
        @endif
    </div>

    @unless ($this->canEdit)
        <flux:callout icon="lock-closed" class="mb-6" data-test="company-readonly">
            <flux:callout.text>{{ __('Only the company owners can edit the profile.') }}</flux:callout.text>
        </flux:callout>
    @endunless

    <form wire:submit="save" class="flex flex-col gap-6">
        <fieldset class="flex flex-col gap-6" @disabled(! $this->canEdit)>
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.name" :label="__('Company name')" required data-test="company-name" />
                <flux:input wire:model="form.legal_name" :label="__('Legal name')" :placeholder="__('e.g. Acme SRL')" />
                <flux:input wire:model="form.tax_id" :label="__('Tax ID')" :description:trailing="__('IDNO / CUI / VAT number')" />
                <flux:select wire:model="form.size" :label="__('Company size')">
                    <flux:select.option value="">{{ __('Not specified') }}</flux:select.option>
                    @foreach (CompanySize::cases() as $size)
                        <flux:select.option :value="$size->value">{{ $size->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:input wire:model="form.industry" :label="__('Industry')" :placeholder="__('e.g. IT, retail, logistics')" />
                <flux:input wire:model="form.website" :label="__('Website')" type="url" placeholder="https://" />
                <flux:input wire:model="form.email" :label="__('Contact email')" type="email" />
                <flux:input wire:model="form.phone" :label="__('Phone')" type="tel" />
                <flux:input wire:model="form.country" :label="__('Country')" />
                <flux:input wire:model="form.city" :label="__('City')" />
            </div>

            <flux:textarea wire:model="form.description" :label="__('About the company')" rows="5" />
        </fieldset>

        @if ($this->canEdit)
            <div>
                <flux:button type="submit" variant="primary" data-test="company-save">
                    {{ $this->company ? __('Save') : __('Create company profile') }}
                </flux:button>
            </div>
        @endif
    </form>
</section>
