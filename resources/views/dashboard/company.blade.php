<div class="flex flex-col gap-4" data-test="dashboard-company">
    @if ($company)
        <div class="flex flex-wrap items-start justify-between gap-4 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <div class="flex flex-col gap-1">
                <div class="flex items-center gap-2">
                    <flux:heading size="lg">{{ $company->name }}</flux:heading>
                    @if ($company->isVerified())
                        <flux:badge color="green" size="sm" icon="check-badge">{{ __('Verified') }}</flux:badge>
                    @else
                        <flux:badge color="amber" size="sm">{{ __('Pending verification') }}</flux:badge>
                    @endif
                </div>
                <flux:text>{{ collect([$company->city, $company->country])->filter()->implode(', ') ?: __('Location not set') }}</flux:text>
                <flux:text class="text-xs">{{ __('Your role: :role', ['role' => auth()->user()->companyRole()?->label()]) }}</flux:text>
            </div>
            <div class="flex gap-2">
                <flux:button size="sm" icon="pencil-square" :href="route('company.profile')" wire:navigate>{{ __('Company profile') }}</flux:button>
                <flux:button size="sm" icon="users" :href="route('company.members')" wire:navigate>{{ __('Members') }}</flux:button>
            </div>
        </div>

        @php
            $applications = $company->applications()->active();
            $stats = [
                ['label' => __('Published postings'), 'value' => $company->jobPosts()->listed()->count(), 'route' => route('company.jobs'), 'test' => 'company-stat-jobs'],
                ['label' => __('Applications'), 'value' => (clone $applications)->count(), 'route' => route('company.jobs'), 'test' => 'company-stat-applications'],
                ['label' => __('New applications'), 'value' => (clone $applications)->whereNull('seen_at')->count(), 'route' => route('company.jobs'), 'test' => 'company-stat-new'],
                ['label' => __('Unread messages'), 'value' => \App\Models\Conversation::unreadCountFor(auth()->user()), 'route' => route('messages.index'), 'test' => 'company-stat-messages'],
            ];
            $recent = (clone $applications)->with(['user', 'job'])->latest('job_applications.id')->limit(5)->get();
        @endphp
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            @foreach ($stats as $stat)
                <a href="{{ $stat['route'] }}" wire:navigate class="rounded-xl border border-zinc-200 p-5 transition hover:border-zinc-400 dark:border-zinc-700 dark:hover:border-zinc-500">
                    <flux:text>{{ $stat['label'] }}</flux:text>
                    <div class="mt-1 text-2xl font-semibold tabular-nums" data-test="{{ $stat['test'] }}">{{ $stat['value'] }}</div>
                </a>
            @endforeach
        </div>

        <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700" data-test="company-recent-applications">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <flux:heading>{{ __('Latest applications') }}</flux:heading>
                <div class="flex flex-wrap gap-2">
                    <flux:button size="sm" icon="magnifying-glass" :href="route('company.candidates')" wire:navigate>{{ __('Find candidates') }}</flux:button>
                    <flux:button size="sm" variant="primary" icon="plus" :href="route('company.jobs.create')" wire:navigate>{{ __('New posting') }}</flux:button>
                </div>
            </div>
            @if ($recent->isEmpty())
                <flux:text class="mt-3">{{ __('No applications yet. Publish a posting so candidates can apply.') }}</flux:text>
            @else
                <ul class="mt-3 divide-y divide-zinc-200 text-sm dark:divide-zinc-700">
                    @foreach ($recent as $application)
                        <li class="flex flex-wrap items-center justify-between gap-2 py-3">
                            <a href="{{ route('company.jobs.applications', $application->job_post_id) }}" wire:navigate class="min-w-0 hover:underline">
                                <span class="font-medium">{{ $application->user->name }}</span>
                                <span class="text-zinc-600 dark:text-zinc-400">· {{ $application->job->text('title', app()->getLocale()) }}</span>
                            </a>
                            <span class="flex items-center gap-2">
                                @if ($application->seen_at === null)
                                    <flux:badge size="sm" color="emerald">{{ __('New') }}</flux:badge>
                                @endif
                                <flux:badge size="sm" :color="$application->status->color()">{{ $application->status->label() }}</flux:badge>
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:text>{{ __('Members') }}</flux:text>
                <div class="mt-1 text-2xl font-semibold" data-test="company-members-count">{{ $company->members()->count() }}</div>
            </div>
            <div class="rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
                <flux:text>{{ __('Pending invitations') }}</flux:text>
                <div class="mt-1 text-2xl font-semibold">{{ $company->invitations()->count() }}</div>
            </div>
        </div>

        @if (! $company->isVerified())
            <flux:callout icon="information-circle" color="amber">
                <flux:callout.text>{{ __('An administrator will verify your company. Complete the profile (legal name, tax ID, website) to speed things up.') }}</flux:callout.text>
            </flux:callout>
        @endif
    @else
        <flux:callout icon="building-office-2">
            <flux:callout.heading>{{ __('Create your company profile') }}</flux:callout.heading>
            <flux:callout.text>{{ __('Your account is a company account, but it is not linked to a company yet.') }}</flux:callout.text>
            <x-slot name="actions">
                <flux:button size="sm" variant="primary" :href="route('company.profile')" wire:navigate data-test="dashboard-create-company">{{ __('Create company profile') }}</flux:button>
            </x-slot>
        </flux:callout>
    @endif
</div>
