<?php

use App\Enums\RecruiterContactChannel;
use App\Models\RecruiterProfile;
use Flux\Flux;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Pagina publică a recrutorului: link, titlu, descriere, canalele de contact și vizibilitatea.
 */
new #[Title('Recruiter page')] class extends Component {
    public string $slug = '';

    public string $headline = '';

    public string $bio = '';

    public bool $is_active = true;

    /** @var list<array{channel: string, value: string}> */
    public array $contacts = [];

    public function mount(): void
    {
        abort_unless(auth()->user()?->isRecruiter(), 403);

        $profile = RecruiterProfile::query()->firstOrCreate(
            ['user_id' => auth()->id()],
            ['slug' => RecruiterProfile::uniqueSlug((string) auth()->user()->name), 'is_active' => true],
        );

        $this->slug = $profile->slug;
        $this->headline = (string) $profile->headline;
        $this->bio = (string) $profile->bio;
        $this->is_active = (bool) $profile->is_active;
        $this->contacts = collect($profile->contacts ?? [])
            ->filter(fn ($item) => is_array($item) && RecruiterContactChannel::tryFrom((string) ($item['channel'] ?? '')) !== null)
            ->map(fn (array $item) => ['channel' => (string) $item['channel'], 'value' => (string) ($item['value'] ?? '')])
            ->values()
            ->all();
    }

    public function addContact(): void
    {
        if (count($this->contacts) < 8) {
            $this->contacts[] = ['channel' => RecruiterContactChannel::Email->value, 'value' => ''];
        }
    }

    public function removeContact(int $index): void
    {
        unset($this->contacts[$index]);
        $this->contacts = array_values($this->contacts);
    }

    public function save(): void
    {
        $profile = RecruiterProfile::query()->where('user_id', auth()->id())->firstOrFail();

        $this->validate([
            'slug' => ['required', 'string', 'min:3', 'max:80', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('recruiter_profiles', 'slug')->ignore($profile->id)],
            'headline' => ['nullable', 'string', 'max:190'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'is_active' => ['boolean'],
            'contacts' => ['array', 'max:8'],
            'contacts.*.channel' => ['required', Rule::enum(RecruiterContactChannel::class)],
            'contacts.*.value' => ['required', 'string', 'max:190'],
        ]);

        // Fiecare canal are propriile reguli (email, link https, handle Telegram etc.).
        foreach ($this->contacts as $index => $contact) {
            $validator = Validator::make(
                ['value' => trim($contact['value'])],
                ['value' => RecruiterContactChannel::from($contact['channel'])->valueRules()],
            );

            if ($validator->fails()) {
                $this->addError("contacts.{$index}.value", $validator->errors()->first('value'));

                return;
            }
        }

        $profile->update([
            'slug' => $this->slug,
            'headline' => trim($this->headline) ?: null,
            'bio' => trim($this->bio) ?: null,
            'is_active' => $this->is_active,
            'contacts' => array_map(
                fn (array $contact) => ['channel' => $contact['channel'], 'value' => trim($contact['value'])],
                $this->contacts,
            ),
        ]);

        Flux::toast(variant: 'success', text: __('Recruiter page saved.'));
    }
};
?>

<div class="mx-auto flex w-full max-w-3xl flex-col gap-6" data-test="recruiter-profile">
    <div>
        <flux:heading size="xl" level="1">{{ __('Recruiter page') }}</flux:heading>
        <flux:subheading>{{ __('Visitors see your name, the Recruiter badge, your contacts and a form to write to you.') }}</flux:subheading>
    </div>

    <flux:callout icon="link" color="emerald">
        <flux:callout.text>
            {{ __('Your public page:') }}
            <a class="font-medium underline" href="{{ route('recruiters.public', ['locale' => app()->getLocale(), 'slug' => $slug]) }}" target="_blank" data-test="recruiter-public-link">{{ route('recruiters.public', ['locale' => app()->getLocale(), 'slug' => $slug]) }}</a>
        </flux:callout.text>
    </flux:callout>

    <form wire:submit="save" class="flex flex-col gap-6" data-test="recruiter-profile-form">
        <flux:switch wire:model="is_active" :label="__('Show my recruiter page')" :description="__('When it is off, the link and the message form are hidden.')" data-test="recruiter-active" />

        <flux:input wire:model="slug" :label="__('Page address')" :description="__('Letters, digits and dashes. The address is part of your public link.')" maxlength="80" required data-test="recruiter-slug" />
        @error('slug') <flux:error name="slug" /> @enderror

        <flux:input wire:model="headline" :label="__('Headline')" :placeholder="__('For example: Tech recruiter, IT and engineering')" maxlength="190" data-test="recruiter-headline-input" />

        <flux:textarea wire:model="bio" :label="__('About you')" rows="4" maxlength="2000" data-test="recruiter-bio-input" />

        <div class="flex flex-col gap-3">
            <flux:heading>{{ __('Contacts') }}</flux:heading>
            <flux:text size="sm">{{ __('Email, Telegram, WhatsApp, LinkedIn, a website or another platform. Pick the channel and write the value.') }}</flux:text>

            @foreach ($contacts as $index => $contact)
                <div class="flex flex-col gap-2 sm:flex-row sm:items-start" wire:key="recruiter-contact-{{ $index }}" data-test="recruiter-contact-row">
                    <flux:select wire:model="contacts.{{ $index }}.channel" class="sm:w-44" :label="__('Channel')" data-test="recruiter-contact-channel">
                        @foreach (RecruiterContactChannel::cases() as $channel)
                            <flux:select.option value="{{ $channel->value }}">{{ $channel->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <div class="flex-1">
                        <flux:input wire:model="contacts.{{ $index }}.value" :label="__('Value')" maxlength="190" data-test="recruiter-contact-value" />
                        @error("contacts.{$index}.value") <flux:error name="contacts.{{ $index }}.value" /> @enderror
                    </div>
                    <flux:button variant="ghost" icon="trash" class="sm:mt-6" wire:click="removeContact({{ $index }})" :label="__('Remove')" data-test="recruiter-contact-remove" />
                </div>
            @endforeach

            <div>
                <flux:button icon="plus" wire:click="addContact" data-test="recruiter-contact-add">{{ __('Add contact') }}</flux:button>
            </div>
        </div>

        <div>
            <flux:button type="submit" variant="primary" data-test="recruiter-save">{{ __('Save') }}</flux:button>
        </div>
    </form>
</div>
