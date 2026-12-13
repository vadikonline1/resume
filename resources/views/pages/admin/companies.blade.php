<?php

use App\Models\Company;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Companies')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Company::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, Company>
     */
    #[Computed]
    public function companies(): LengthAwarePaginator
    {
        return Company::query()
            ->withCount('members')
            ->with('owners')
            ->when($this->search !== '', function ($query) {
                $term = '%'.mb_strtolower(trim($this->search)).'%';
                $query->where(fn ($q) => $q->whereRaw('LOWER(name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(legal_name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(tax_id) LIKE ?', [$term]));
            })
            ->when($this->status === 'verified', fn ($query) => $query->whereNotNull('verified_at'))
            ->when($this->status === 'pending', fn ($query) => $query->whereNull('verified_at'))
            ->latest()
            ->paginate(20);
    }

    public function toggleVerification(int $companyId): void
    {
        $company = Company::findOrFail($companyId);
        $this->authorize('verify', $company);

        $company->verified_at = $company->isVerified() ? null : now();
        $company->save();

        Flux::toast(variant: 'success', text: $company->isVerified()
            ? __(':company is now verified.', ['company' => $company->name])
            : __('Verification removed for :company.', ['company' => $company->name]));
    }
}; ?>

<section class="flex w-full flex-col gap-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('Companies') }}</flux:heading>
        <flux:subheading>{{ __('Verify companies and see who manages them.') }}</flux:subheading>
    </div>

    <div class="flex flex-col gap-3 sm:flex-row">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search by name or tax ID')" class="sm:max-w-xs" data-test="companies-search" />
        <flux:select wire:model.live="status" class="sm:max-w-52" data-test="companies-status-filter">
            <flux:select.option value="">{{ __('Any status') }}</flux:select.option>
            <flux:select.option value="verified">{{ __('Verified') }}</flux:select.option>
            <flux:select.option value="pending">{{ __('Pending verification') }}</flux:select.option>
        </flux:select>
    </div>

    <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
        <table class="w-full text-start text-sm" data-test="companies-table">
            <thead class="bg-zinc-50 text-xs uppercase text-zinc-500 dark:bg-zinc-900">
                <tr>
                    <th class="px-4 py-3 text-start font-medium">{{ __('Company') }}</th>
                    <th class="px-4 py-3 text-start font-medium">{{ __('Owners') }}</th>
                    <th class="px-4 py-3 text-start font-medium">{{ __('Members') }}</th>
                    <th class="px-4 py-3 text-start font-medium">{{ __('Status') }}</th>
                    <th class="px-4 py-3 text-start font-medium">{{ __('Created') }}</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($this->companies as $company)
                    <tr wire:key="company-{{ $company->id }}">
                        <td class="px-4 py-3">
                            <flux:link :href="route('admin.companies.show', $company)" wire:navigate class="font-medium">{{ $company->name }}</flux:link>
                            <div class="text-xs text-zinc-500">{{ collect([$company->tax_id, $company->city])->filter()->implode(' · ') }}</div>
                        </td>
                        <td class="px-4 py-3">{{ $company->owners->pluck('name')->implode(', ') ?: '—' }}</td>
                        <td class="px-4 py-3">{{ $company->members_count }}</td>
                        <td class="px-4 py-3">
                            @if ($company->isVerified())
                                <flux:badge size="sm" color="green">{{ __('Verified') }}</flux:badge>
                            @else
                                <flux:badge size="sm" color="amber">{{ __('Pending verification') }}</flux:badge>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-4 py-3">{{ $company->created_at?->isoFormat('ll') }}</td>
                        <td class="px-4 py-3 text-end">
                            <flux:button size="sm" :variant="$company->isVerified() ? 'ghost' : 'primary'" wire:click="toggleVerification({{ $company->id }})" data-test="company-verify-{{ $company->id }}">
                                {{ $company->isVerified() ? __('Remove verification') : __('Verify') }}
                            </flux:button>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-6 text-center text-zinc-500">{{ __('No companies found.') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $this->companies->links() }}
</section>
