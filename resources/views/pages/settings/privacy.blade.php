<?php

use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Privacy settings')] class extends Component {
    //
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Privacy settings') }}</flux:heading>

    <x-pages::settings.layout :heading="__('Privacy and data')" :subheading="__('Download a copy of your data or delete your account')">
        <div class="space-y-8">
            <div class="space-y-3">
                <flux:heading size="lg">{{ __('Download your data') }}</flux:heading>
                <flux:text>
                    {{ __('You get a ZIP file with your account details, your CVs as data (JSON) and a PDF of each CV in every language. Your password is asked again before the download.') }}
                </flux:text>
                <flux:button :href="route('data-export.download')" icon="arrow-down-tray" data-test="data-export-button">
                    {{ __('Download my data') }}
                </flux:button>
            </div>

            <div class="space-y-3">
                <flux:heading size="lg">{{ __('Delete your account') }}</flux:heading>
                <flux:text>
                    {{ __('Deleting your account hides your CVs at once and permanently deletes all of your data after :days days.', ['days' => config('gdpr.account_purge_after_days')]) }}
                </flux:text>
                <flux:button :href="route('profile.edit')" variant="danger" wire:navigate>
                    {{ __('Go to account deletion') }}
                </flux:button>
            </div>

            <div class="space-y-3">
                <flux:heading size="lg">{{ __('Privacy policy and terms') }}</flux:heading>
                <div class="flex flex-wrap gap-4">
                    <flux:link :href="route('legal.privacy', ['locale' => app()->getLocale()])">{{ __('Privacy policy') }}</flux:link>
                    <flux:link :href="route('legal.terms', ['locale' => app()->getLocale()])">{{ __('Terms of use') }}</flux:link>
                </div>
            </div>
        </div>
    </x-pages::settings.layout>
</section>
