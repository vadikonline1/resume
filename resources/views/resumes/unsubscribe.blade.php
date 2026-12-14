{{-- Dezabonare de la trimiterile de CV-uri (docs/PLAN.md §8). Confirmarea se face prin POST. --}}
<x-layouts::auth :title="__('Unsubscribe')">
    <div class="flex flex-col gap-4 text-center" data-test="unsubscribe-page">
        <flux:heading size="lg">{{ __('Unsubscribe') }}</flux:heading>

        @if ($done)
            <flux:callout icon="check-circle" data-test="unsubscribe-done">
                <flux:callout.text>{{ __(':email will no longer receive CVs through this platform.', ['email' => $email]) }}</flux:callout.text>
            </flux:callout>
        @else
            <flux:text>{{ __('Confirm that :email should no longer receive CVs through this platform.', ['email' => $email]) }}</flux:text>

            <form method="POST" action="{{ request()->fullUrl() }}" class="flex flex-col gap-3">
                @csrf
                <flux:button type="submit" variant="primary" data-test="unsubscribe-confirm">{{ __('Unsubscribe') }}</flux:button>
            </form>
        @endif
    </div>
</x-layouts::auth>
