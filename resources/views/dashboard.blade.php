@php($user = auth()->user())

<x-layouts::app :title="__('Dashboard')">
    <div class="flex w-full flex-1 flex-col gap-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <flux:heading size="xl" level="1">{{ __('Welcome, :name!', ['name' => $user->name]) }}</flux:heading>
                <flux:subheading>{{ __('Your account type: :role', ['role' => $user->role->label()]) }}</flux:subheading>
            </div>
            <flux:badge :color="match ($user->role) { \App\Enums\UserRole::Admin => 'red', \App\Enums\UserRole::Company => 'blue', default => 'zinc' }" data-test="dashboard-role">
                {{ $user->role->label() }}
            </flux:badge>
        </div>

        @switch($user->role)
            @case(\App\Enums\UserRole::Admin)
                @include('dashboard.admin')
                @break
            @case(\App\Enums\UserRole::Company)
                @include('dashboard.company', ['company' => $user->company()])
                @break
            @default
                @include('dashboard.person')
        @endswitch
    </div>
</x-layouts::app>
