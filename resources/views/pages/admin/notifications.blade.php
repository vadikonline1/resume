<?php

use App\Models\NotificationLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Sent notifications')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $channel = '';

    #[Url(except: '')]
    public string $type = '';

    public function mount(): void
    {
        $this->authorize('admin');
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'channel', 'type'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, NotificationLog>
     */
    #[Computed]
    public function logs(): LengthAwarePaginator
    {
        return NotificationLog::query()
            ->when($this->search !== '', function ($query) {
                $term = '%'.trim($this->search).'%';
                $query->where(fn ($q) => $q
                    ->whereLike('to', $term)
                    ->orWhereLike('subject', $term)
                    ->orWhereLike('from', $term));
            })
            ->when($this->channel !== '', fn ($query) => $query->where('channel', $this->channel))
            ->when($this->type !== '', fn ($query) => $query->where('type', $this->type))
            ->latest('sent_at')
            ->latest('id')
            ->paginate(25);
    }

    /**
     * @return Collection<int, string>
     */
    #[Computed]
    public function channels(): Collection
    {
        return NotificationLog::query()->distinct()->orderBy('channel')->pluck('channel');
    }

    /**
     * @return Collection<int, string>
     */
    #[Computed]
    public function types(): Collection
    {
        return NotificationLog::query()->whereNotNull('type')->distinct()->orderBy('type')->pluck('type');
    }
}; ?>

<section class="flex w-full flex-col gap-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('Sent notifications') }}</flux:heading>
        <flux:subheading>{{ __('Every email and notification sent by the platform, with its full content. Entries older than :days days are deleted automatically.', ['days' => (int) config('notifications.log_retention_days', 90)]) }}</flux:subheading>
    </div>

    <div class="flex flex-col gap-3 sm:flex-row">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search by recipient, sender or subject')" class="sm:max-w-sm" data-test="notifications-search" />
        <flux:select wire:model.live="channel" class="sm:max-w-40">
            <flux:select.option value="">{{ __('All channels') }}</flux:select.option>
            @foreach ($this->channels as $option)
                <flux:select.option :value="$option">{{ $option }}</flux:select.option>
            @endforeach
        </flux:select>
        <flux:select wire:model.live="type" class="sm:max-w-64">
            <flux:select.option value="">{{ __('All types') }}</flux:select.option>
            @foreach ($this->types as $option)
                <flux:select.option :value="$option">{{ class_basename($option) }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    <flux:table :paginate="$this->logs" data-test="notifications-table">
        <flux:table.columns>
            <flux:table.column>{{ __('Sent at') }}</flux:table.column>
            <flux:table.column>{{ __('Recipient') }}</flux:table.column>
            <flux:table.column>{{ __('Subject') }}</flux:table.column>
            <flux:table.column>{{ __('Type') }}</flux:table.column>
            <flux:table.column>{{ __('Channel') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @forelse ($this->logs as $log)
                <flux:table.row :key="$log->id">
                    <flux:table.cell class="whitespace-nowrap">{{ $log->sent_at->isoFormat('lll') }}</flux:table.cell>
                    <flux:table.cell>{{ NotificationLog::shortList($log->to, 50) ?: '—' }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:link :href="route('admin.notifications.show', $log)" wire:navigate data-test="notification-link-{{ $log->id }}">{{ \Illuminate\Support\Str::limit((string) $log->subject, 70) ?: __('(no subject)') }}</flux:link>
                    </flux:table.cell>
                    <flux:table.cell><flux:badge size="sm">{{ $log->typeName() }}</flux:badge></flux:table.cell>
                    <flux:table.cell>{{ $log->channel }}</flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="5" class="text-center text-zinc-500">{{ __('No notifications have been sent yet.') }}</flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>
</section>
