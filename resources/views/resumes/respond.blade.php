{{-- Răspunsul companiei din emailul de trimitere (docs/PLAN.md §8, §10). Confirmarea se face prin POST. --}}
<x-layouts::auth :title="__('Answer to the candidate')">
    <div class="flex flex-col gap-4 text-center" data-test="respond-page">
        <flux:heading size="lg">{{ __('Answer to the candidate') }}</flux:heading>

        @if ($done)
            <flux:callout icon="check-circle" data-test="respond-done">
                <flux:callout.text>{{ __('Thank you. The answer is saved: :status.', ['status' => $status->label()]) }}</flux:callout.text>
            </flux:callout>
        @else
            <flux:text>{{ __('Confirm that the answer for :email is: :status.', ['email' => $email, 'status' => $status->label()]) }}</flux:text>

            <form method="POST" action="{{ request()->fullUrl() }}" class="flex flex-col gap-3">
                @csrf
                <flux:button type="submit" variant="primary" data-test="respond-confirm">{{ $status->actionLabel() }}</flux:button>
            </form>
        @endif
    </div>
</x-layouts::auth>
