@php($unread = \App\Models\RecruiterMessage::query()->where('recruiter_id', auth()->id())->whereNull('read_at')->count())
@php($slug = \App\Models\RecruiterProfile::query()->where('user_id', auth()->id())->value('slug'))

<div class="grid gap-4 md:grid-cols-2" data-test="dashboard-recruiter">
    <div class="flex flex-col gap-2 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
        <flux:icon name="inbox" class="size-6 text-zinc-500" />
        <flux:heading>{{ __('Messages') }}</flux:heading>
        <flux:text>{{ __('People who want to change jobs or look for new positions can write to you here.') }}</flux:text>
        <div class="mt-auto flex items-center gap-3">
            <flux:button size="sm" variant="primary" :href="route('recruiter.messages')" wire:navigate data-test="dashboard-recruiter-messages">{{ __('Open inbox') }}</flux:button>
            <flux:text size="sm" data-test="dashboard-recruiter-unread">{{ trans_choice(':count unread message|:count unread messages', $unread, ['count' => $unread]) }}</flux:text>
        </div>
    </div>
    <div class="flex flex-col gap-2 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
        <flux:icon name="identification" class="size-6 text-zinc-500" />
        <flux:heading>{{ __('Recruiter page') }}</flux:heading>
        <flux:text>{{ __('Your name, badge, contacts and a message form. Anyone with the link can reach you.') }}</flux:text>
        <div class="mt-auto flex flex-wrap items-center gap-3">
            <flux:button size="sm" :href="route('recruiter.profile')" wire:navigate data-test="dashboard-recruiter-profile">{{ __('Edit my page') }}</flux:button>
            @if ($slug)
                <flux:button size="sm" variant="ghost" icon="arrow-top-right-on-square" :href="route('recruiters.public', ['locale' => app()->getLocale(), 'slug' => $slug])" target="_blank">{{ __('View public page') }}</flux:button>
            @endif
        </div>
    </div>
</div>
