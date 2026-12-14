<?php

use App\Models\NotificationLog;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Notification')] class extends Component {
    public NotificationLog $log;

    public function mount(NotificationLog $log): void
    {
        $this->authorize('admin');
        $this->log = $log;
    }
}; ?>

<section class="flex w-full flex-col gap-6" data-test="notification-detail">
    <div class="flex flex-col gap-2">
        <flux:link :href="route('admin.notifications')" wire:navigate class="text-sm" icon="arrow-left">{{ __('Back to sent notifications') }}</flux:link>
        <flux:heading size="xl" level="1">{{ $log->subject ?: __('(no subject)') }}</flux:heading>
        <flux:subheading>{{ $log->sent_at->isoFormat('LLLL') }} · {{ $log->channel }} · {{ $log->type ?? '—' }}</flux:subheading>
    </div>

    <dl class="grid gap-x-6 gap-y-3 rounded-xl border border-zinc-200 p-5 text-sm sm:grid-cols-[10rem_1fr] dark:border-zinc-700">
        @foreach ([
            __('From') => $log->from,
            __('To') => $log->to,
            __('Cc') => $log->cc,
            __('Bcc') => $log->bcc,
            __('Reply-To') => $log->reply_to,
            __('Message ID') => $log->message_id,
            __('Notification ID') => $log->notification_id,
            __('Recipient account') => $log->notifiable_type ? class_basename($log->notifiable_type).' #'.$log->notifiable_id : null,
        ] as $label => $value)
            @if (filled($value))
                <dt class="font-medium text-zinc-500">{{ $label }}</dt>
                <dd class="break-all">{{ $value }}</dd>
            @endif
        @endforeach
    </dl>

    @if (filled($log->attachments))
        <div class="flex flex-col gap-2">
            <flux:heading>{{ __('Attachments') }}</flux:heading>
            <ul class="list-inside list-disc text-sm">
                @foreach ($log->attachments as $attachment)
                    <li>{{ $attachment['name'] }} <span class="text-zinc-500">({{ $attachment['content_type'] }}, {{ \Illuminate\Support\Number::fileSize($attachment['size']) }})</span></li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (filled($log->html_body))
        <div class="flex flex-col gap-2">
            <flux:heading>{{ __('HTML content') }}</flux:heading>
            {{-- sandbox fără allow-scripts: HTML-ul emailului nu poate rula cod în panoul de admin --}}
            <iframe sandbox="" referrerpolicy="no-referrer" srcdoc="{{ $log->html_body }}" title="{{ __('HTML content') }}" class="h-[36rem] w-full rounded-xl border border-zinc-200 bg-white dark:border-zinc-700" data-test="notification-html"></iframe>
            <details class="text-sm">
                <summary class="cursor-pointer text-zinc-500">{{ __('HTML source') }}</summary>
                <pre class="mt-2 max-h-96 overflow-auto whitespace-pre-wrap rounded-lg bg-zinc-100 p-4 font-mono text-xs dark:bg-zinc-800">{{ $log->html_body }}</pre>
            </details>
        </div>
    @endif

    @if (filled($log->text_body))
        <div class="flex flex-col gap-2">
            <flux:heading>{{ __('Text content') }}</flux:heading>
            <pre class="max-h-[36rem] overflow-auto whitespace-pre-wrap rounded-xl bg-zinc-100 p-4 font-mono text-xs dark:bg-zinc-800" data-test="notification-text">{{ $log->text_body }}</pre>
        </div>
    @endif

    @if (filled($log->payload))
        <div class="flex flex-col gap-2">
            <flux:heading>{{ __('Data') }}</flux:heading>
            <pre class="max-h-[36rem] overflow-auto whitespace-pre-wrap rounded-xl bg-zinc-100 p-4 font-mono text-xs dark:bg-zinc-800">{{ $log->payload }}</pre>
        </div>
    @endif

    @if (filled($log->headers))
        <details class="text-sm">
            <summary class="cursor-pointer font-medium">{{ __('Headers') }}</summary>
            <pre class="mt-2 max-h-96 overflow-auto whitespace-pre-wrap rounded-lg bg-zinc-100 p-4 font-mono text-xs dark:bg-zinc-800">{{ $log->headers }}</pre>
        </details>
    @endif
</section>
