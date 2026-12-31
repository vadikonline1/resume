{{-- Cronologia unei aplicări (docs/PLAN.md §8, §10). $events: ApplicationEvent-uri, de la cea mai veche. $forCompany: textele din perspectiva companiei. --}}
<ol class="flex flex-col gap-3 border-s border-zinc-200 ps-4 text-sm dark:border-zinc-700" data-test="application-timeline">
    @forelse ($events as $event)
        @php($text = match ($event->type) {
            \App\Models\ApplicationEvent::TYPE_APPLIED => ($forCompany ?? false) ? __('The candidate applied') : __('You applied'),
            \App\Models\ApplicationEvent::TYPE_SENT => __('CV sent by email'),
            \App\Models\ApplicationEvent::TYPE_OPENED => $event->actor ? __('CV opened by :actor', ['actor' => $event->actor]) : __('CV opened'),
            \App\Models\ApplicationEvent::TYPE_WITHDRAWN => ($forCompany ?? false) ? __('The candidate withdrew the application') : __('You withdrew the application'),
            \App\Models\ApplicationEvent::TYPE_NO_RESPONSE => __('No reply after :months months', ['months' => config('resumes.send.no_response_months')]),
            default => __('Status set to :status', ['status' => $event->status?->label() ?? '—']),
        })
        <li class="relative" data-test="timeline-event" data-type="{{ $event->type }}">
            <span class="absolute -start-[1.3rem] top-1.5 size-2 rounded-full bg-zinc-400 dark:bg-zinc-500" aria-hidden="true"></span>
            <div class="text-xs text-zinc-500">{{ $event->occurred_at->translatedFormat('d M Y, H:i') }}</div>
            <div class="text-zinc-800 dark:text-zinc-200">{{ $text }}</div>
        </li>
    @empty
        <li class="text-zinc-500" data-test="timeline-empty">{{ __('Nothing has happened yet.') }}</li>
    @endforelse
</ol>
