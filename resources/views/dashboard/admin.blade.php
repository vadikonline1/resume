@php
    $stats = [
        ['label' => __('Users'), 'value' => \App\Models\User::count(), 'route' => route('admin.users')],
        ['label' => __('Candidates'), 'value' => \App\Models\User::where('role', \App\Enums\UserRole::Person)->count(), 'route' => route('admin.users', ['role' => 'person'])],
        ['label' => __('Companies'), 'value' => \App\Models\Company::count(), 'route' => route('admin.companies')],
        ['label' => __('Pending verification'), 'value' => \App\Models\Company::whereNull('verified_at')->count(), 'route' => route('admin.companies', ['status' => 'pending'])],
    ];
@endphp

<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4" data-test="dashboard-admin">
    @foreach ($stats as $stat)
        <a href="{{ $stat['route'] }}" wire:navigate class="rounded-xl border border-zinc-200 p-5 transition hover:border-zinc-400 dark:border-zinc-700 dark:hover:border-zinc-500">
            <flux:text>{{ $stat['label'] }}</flux:text>
            <div class="mt-1 text-2xl font-semibold">{{ $stat['value'] }}</div>
        </a>
    @endforeach
</div>

<div class="flex gap-2">
    <flux:button icon="shield-check" :href="route('admin.index')" wire:navigate>{{ __('Administration') }}</flux:button>
</div>
