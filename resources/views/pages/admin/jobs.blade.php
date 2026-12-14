<?php

use App\Enums\JobStatus;
use App\Models\JobPost;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Job postings')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $status = '';

    public ?int $rejectingId = null;

    public string $rejectNote = '';

    public function mount(): void
    {
        $this->authorize('moderate', JobPost::class);
    }

    public function updated(string $property): void
    {
        if ($property === 'status') {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, JobPost>
     */
    #[Computed]
    public function jobs(): LengthAwarePaginator
    {
        return JobPost::query()
            ->with('company')
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->latest('updated_at')
            ->paginate(20);
    }

    public function openReject(int $id): void
    {
        $this->rejectingId = $id;
        $this->rejectNote = '';
        $this->resetValidation();

        Flux::modal('reject-job')->show();
    }

    public function reject(): void
    {
        $this->authorize('moderate', JobPost::class);

        $data = $this->validate([
            'rejectNote' => ['required', 'string', 'min:5', 'max:1000'],
        ], [], ['rejectNote' => __('Reason')]);

        $job = JobPost::findOrFail($this->rejectingId);
        $job->reject($data['rejectNote']);

        Flux::modal('reject-job')->close();
        $this->rejectingId = null;
        unset($this->jobs);

        Flux::toast(variant: 'success', text: __('The posting was rejected. The company sees the reason.'));
    }

    public function restore(int $id): void
    {
        $this->authorize('moderate', JobPost::class);

        JobPost::findOrFail($id)->restoreToDraft();
        unset($this->jobs);

        Flux::toast(text: __('The posting was restored as a draft. The company can publish it again.'));
    }

    public function close(int $id): void
    {
        $this->authorize('moderate', JobPost::class);

        JobPost::findOrFail($id)->close();
        unset($this->jobs);

        Flux::toast(text: __('The job posting is closed.'));
    }
}; ?>

<section class="flex w-full flex-col gap-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('Job postings') }}</flux:heading>
        <flux:subheading>{{ __('Review the postings of companies. You can reject a posting with a reason, or restore it.') }}</flux:subheading>
    </div>

    <div class="flex flex-col gap-3 sm:flex-row">
        <flux:select wire:model.live="status" class="sm:max-w-56" :label="__('Status')" data-test="admin-jobs-status">
            <flux:select.option value="">{{ __('Any status') }}</flux:select.option>
            @foreach (JobStatus::cases() as $option)
                <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
        <table class="w-full text-start text-sm" data-test="admin-jobs-table">
            <thead class="bg-zinc-50 text-xs uppercase text-zinc-500 dark:bg-zinc-900">
                <tr>
                    <th class="px-4 py-3 text-start font-medium">{{ __('Posting') }}</th>
                    <th class="px-4 py-3 text-start font-medium">{{ __('Company') }}</th>
                    <th class="px-4 py-3 text-start font-medium">{{ __('Status') }}</th>
                    <th class="px-4 py-3 text-start font-medium">{{ __('Visible until') }}</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                @forelse ($this->jobs as $job)
                    <tr wire:key="admin-job-{{ $job->id }}" data-test="admin-job-row">
                        <td class="px-4 py-3">
                            <flux:link :href="route('jobs.show', ['locale' => app()->getLocale(), 'job' => $job->id])" target="_blank" class="font-medium">{{ $job->text('title', app()->getLocale()) }}</flux:link>
                            @if ($job->moderation_note)
                                <div class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $job->moderation_note }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3">{{ $job->company->name }}</td>
                        <td class="px-4 py-3"><flux:badge size="sm" :color="$job->status->color()">{{ $job->status->label() }}</flux:badge></td>
                        <td class="whitespace-nowrap px-4 py-3">{{ $job->status === JobStatus::Published ? $job->expires_at?->isoFormat('ll') : '—' }}</td>
                        <td class="px-4 py-3 text-end">
                            <div class="flex justify-end gap-2">
                                @if ($job->status === JobStatus::Rejected)
                                    <flux:button size="sm" wire:click="restore({{ $job->id }})" data-test="admin-job-restore-{{ $job->id }}">{{ __('Restore') }}</flux:button>
                                @elseif ($job->status !== JobStatus::Closed)
                                    <flux:button size="sm" variant="danger" wire:click="openReject({{ $job->id }})" data-test="admin-job-reject-{{ $job->id }}">{{ __('Reject') }}</flux:button>
                                @endif
                                @if ($job->status === JobStatus::Published)
                                    <flux:button size="sm" variant="ghost" wire:click="close({{ $job->id }})" data-test="admin-job-close-{{ $job->id }}">{{ __('Close') }}</flux:button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" class="px-4 py-6 text-center text-zinc-500">{{ __('No job postings found.') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>{{ $this->jobs->links() }}</div>

    <flux:modal name="reject-job" class="w-full max-w-md">
        <form wire:submit="reject" class="flex flex-col gap-5" data-test="reject-job-form">
            <div>
                <flux:heading size="lg">{{ __('Reject the posting') }}</flux:heading>
                <flux:text>{{ __('The company sees this reason in its panel, so write it clearly.') }}</flux:text>
            </div>
            <flux:textarea wire:model="rejectNote" :label="__('Reason')" rows="4" required data-test="reject-note" />
            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button type="submit" variant="danger" data-test="reject-confirm">{{ __('Reject') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</section>
