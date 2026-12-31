<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')
    </head>
    <body class="min-h-screen bg-white dark:bg-zinc-800">
        <flux:sidebar sticky collapsible="mobile" class="border-e border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate />
                <flux:sidebar.collapse class="lg:hidden" />
            </flux:sidebar.header>

            <flux:sidebar.nav>
                <flux:sidebar.group :heading="__('Platform')" class="grid">
                    <flux:sidebar.item icon="home" :href="route('home')" :current="request()->routeIs('home', 'home.localized')" wire:navigate>
                        {{ __('Home') }}
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="layout-grid" :href="route('dashboard')" :current="request()->routeIs('dashboard')" wire:navigate>
                        {{ __('Dashboard') }}
                    </flux:sidebar.item>
                    <flux:sidebar.item icon="briefcase" :href="route('jobs.index', app()->getLocale())" :current="request()->routeIs('jobs.*')" data-test="nav-jobs">
                        {{ __('Job postings') }}
                    </flux:sidebar.item>
                </flux:sidebar.group>

                @php($unreadConversations = auth()->user()->isPerson() || auth()->user()->isCompany() ? \App\Models\Conversation::unreadCountFor(auth()->user()) : 0)
                @if (auth()->user()->isPerson())
                    <flux:sidebar.group :heading="__('CV')" class="grid" data-test="nav-resumes">
                        <flux:sidebar.item icon="document-text" :href="route('resumes.index')" :current="request()->routeIs('resumes.*')" wire:navigate>
                            {{ __('My CVs') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="clipboard-document-list" :href="route('applications.index')" :current="request()->routeIs('applications.*')" wire:navigate data-test="nav-applications">
                            {{ __('My applications') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="chat-bubble-left-right" :href="route('messages.index')" :current="request()->routeIs('messages.*')" :badge="$unreadConversations ?: null" badge:color="emerald" wire:navigate data-test="nav-messages">
                            {{ __('Messages') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="chart-bar" :href="route('stats')" :current="request()->routeIs('stats')" wire:navigate data-test="nav-stats">
                            {{ __('Statistics') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endif

                @if (auth()->user()->isRecruiter())
                    <flux:sidebar.group :heading="__('Recruiter')" class="grid" data-test="nav-recruiter">
                        <flux:sidebar.item icon="inbox" :href="route('recruiter.messages')" :current="request()->routeIs('recruiter.messages')" wire:navigate data-test="nav-recruiter-messages">
                            {{ __('Messages') }}
                            @php($unreadMessages = \App\Models\RecruiterMessage::query()->where('recruiter_id', auth()->id())->whereNull('read_at')->count())
                            @if ($unreadMessages)
                                <flux:badge size="sm" color="emerald" class="ml-auto">{{ $unreadMessages }}</flux:badge>
                            @endif
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="identification" :href="route('recruiter.profile')" :current="request()->routeIs('recruiter.profile')" wire:navigate data-test="nav-recruiter-profile">
                            {{ __('Recruiter page') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endif

                @if (auth()->user()->isCompany())
                    <flux:sidebar.group :heading="__('Company')" class="grid" data-test="nav-company">
                        <flux:sidebar.item icon="building-office-2" :href="route('company.profile')" :current="request()->routeIs('company.profile')" wire:navigate>
                            {{ __('Company profile') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="users" :href="route('company.members')" :current="request()->routeIs('company.members')" wire:navigate>
                            {{ __('Members') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="briefcase" :href="route('company.jobs')" :current="request()->routeIs('company.jobs*', 'company.applications.*')" wire:navigate data-test="nav-company-jobs">
                            {{ __('Our postings') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="magnifying-glass" :href="route('company.candidates')" :current="request()->routeIs('company.candidates')" wire:navigate data-test="nav-company-candidates">
                            {{ __('Find candidates') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="chat-bubble-left-right" :href="route('messages.index')" :current="request()->routeIs('messages.*')" :badge="$unreadConversations ?: null" badge:color="emerald" wire:navigate data-test="nav-messages">
                            {{ __('Messages') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="key" :href="route('company.api-tokens')" :current="request()->routeIs('company.api-tokens')" wire:navigate data-test="nav-company-api">
                            {{ __('API') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endif

                @can('admin')
                    <flux:sidebar.group :heading="__('Administration')" class="grid" data-test="nav-admin">
                        <flux:sidebar.item icon="shield-check" :href="route('admin.index')" :current="request()->routeIs('admin.index')" wire:navigate>
                            {{ __('Overview') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="user-group" :href="route('admin.users')" :current="request()->routeIs('admin.users')" wire:navigate>
                            {{ __('Users') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="building-office" :href="route('admin.companies')" :current="request()->routeIs('admin.companies', 'admin.companies.show')" wire:navigate>
                            {{ __('Companies') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="briefcase" :href="route('admin.jobs')" :current="request()->routeIs('admin.jobs')" wire:navigate data-test="nav-admin-jobs">
                            {{ __('Job postings') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="envelope" :href="route('admin.notifications')" :current="request()->routeIs('admin.notifications', 'admin.notifications.show')" wire:navigate>
                            {{ __('Notifications') }}
                        </flux:sidebar.item>
                        <flux:sidebar.item icon="cog-6-tooth" :href="route('admin.settings')" :current="request()->routeIs('admin.settings')" wire:navigate>
                            {{ __('Settings') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endcan
            </flux:sidebar.nav>

            <flux:spacer />

            @can('admin')
                <flux:sidebar.nav>
                    <flux:sidebar.item icon="folder-git-2" href="https://github.com/vadikonline1/resume" target="_blank">
                        {{ __('Repository') }}
                    </flux:sidebar.item>

                    <flux:sidebar.item icon="book-open-text" href="https://github.com/vadikonline1/resume#readme" target="_blank">
                        {{ __('Documentation') }}
                    </flux:sidebar.item>
                </flux:sidebar.nav>
            @endcan

            <div class="hidden px-1 lg:block">
                <x-locale-switcher position="top" align="start" />
            </div>

            <x-desktop-user-menu class="hidden lg:block" :name="auth()->user()->name" />
        </flux:sidebar>

        <!-- Mobile User Menu -->
        <flux:header class="lg:hidden">
            <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

            <flux:spacer />

            <x-locale-switcher class="me-2" />

            <flux:dropdown position="top" align="end">
                <flux:profile
                    :initials="auth()->user()->initials()"
                    icon-trailing="chevron-down"
                />

                <flux:menu>
                    <flux:menu.radio.group>
                        <div class="p-0 text-sm font-normal">
                            <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
                                <flux:avatar
                                    :name="auth()->user()->name"
                                    :initials="auth()->user()->initials()"
                                />

                                <div class="grid flex-1 text-start text-sm leading-tight">
                                    <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                                    <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
                                </div>
                            </div>
                        </div>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <flux:menu.radio.group>
                        <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                            {{ __('Settings') }}
                        </flux:menu.item>
                    </flux:menu.radio.group>

                    <flux:menu.separator />

                    <form method="POST" action="{{ route('logout') }}" class="w-full">
                        @csrf
                        <flux:menu.item
                            as="button"
                            type="submit"
                            icon="arrow-right-start-on-rectangle"
                            class="w-full cursor-pointer"
                            data-test="logout-button"
                        >
                            {{ __('Log out') }}
                        </flux:menu.item>
                    </form>
                </flux:menu>
            </flux:dropdown>
        </flux:header>

        {{ $slot }}

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
