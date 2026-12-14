<?php

use App\Support\SecretsEnvironment;
use Flux\Flux;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Settings')] class extends Component {
    /** @var array<string, string> valorile noi, doar pentru cheile lipsă */
    public array $values = [];

    public string $customKey = '';

    public string $customValue = '';

    public function mount(): void
    {
        $this->authorize('admin');
    }

    /**
     * @return array<string, array{label: string, keys: array<string, array<string, mixed>>}>
     */
    #[Computed]
    public function groups(): array
    {
        $groups = [];

        foreach ((array) config('settings.groups', []) as $groupKey => $group) {
            $keys = [];

            foreach ((array) ($group['keys'] ?? []) as $key => $definition) {
                $keys[$key] = $this->describe($key, (array) $definition);
            }

            $groups[$groupKey] = ['label' => __((string) ($group['label'] ?? $groupKey)), 'keys' => $keys];
        }

        // Chei din fișier care nu sunt în lista cunoscută (adăugate manual sau din formularul „Altă variabilă”).
        $known = collect($groups)->flatMap(fn ($group) => array_keys($group['keys']))->all();
        $other = [];

        foreach (array_keys(SecretsEnvironment::readFile()) as $key) {
            if (! in_array($key, $known, true)) {
                $other[$key] = $this->describe($key, ['type' => 'secret', 'label' => $key]);
            }
        }

        if ($other !== []) {
            $groups['other'] = ['label' => __('Other variables'), 'keys' => $other];
        }

        return $groups;
    }

    #[Computed]
    public function path(): string
    {
        return SecretsEnvironment::path();
    }

    #[Computed]
    public function writable(): bool
    {
        return SecretsEnvironment::isWritable();
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<string, mixed>
     */
    private function describe(string $key, array $definition): array
    {
        return [
            'type' => (string) ($definition['type'] ?? 'text'),
            'label' => __((string) ($definition['label'] ?? $key)),
            'options' => (array) ($definition['options'] ?? []),
            'source' => SecretsEnvironment::source($key),
            'locked' => SecretsEnvironment::isLocked($key),
        ];
    }

    /**
     * Salvează în fișier valorile completate pentru cheile goale.
     */
    public function save(): void
    {
        $this->authorize('admin');

        $definitions = collect($this->groups)->flatMap(fn ($group) => $group['keys'])->all();
        $filled = collect($this->values)
            ->map(fn ($value) => trim((string) $value))
            ->filter(fn ($value, $key) => $value !== '' && isset($definitions[$key]))
            ->all();

        if ($filled === []) {
            Flux::toast(variant: 'warning', text: __('Fill in at least one empty value.'));

            return;
        }

        $rules = [];
        foreach ($filled as $key => $value) {
            $definition = $definitions[$key];

            if ($definition['locked']) {
                $this->addError('values.'.$key, __('This value already exists and can only be changed in the file.'));

                return;
            }

            $rules['values.'.$key] = match ($definition['type']) {
                'url' => ['url', 'max:255'],
                'email' => ['email', 'max:255'],
                'integer' => ['integer', 'min:0', 'max:65535'],
                'select' => [Rule::in($definition['options'])],
                default => ['string', 'max:1000', 'not_regex:/[\r\n]/'],
            };
        }

        Validator::make(['values' => $filled], $rules, [], collect($filled)->mapWithKeys(fn ($v, $key) => ['values.'.$key => $key])->all())->validate();

        $this->persist($filled);
    }

    /**
     * Adaugă o variabilă care nu este în lista cunoscută.
     */
    public function addCustom(): void
    {
        $this->authorize('admin');

        $this->customKey = strtoupper(trim($this->customKey));

        $this->validate([
            'customKey' => [
                'required',
                'regex:/^[A-Z][A-Z0-9_]{1,63}$/',
                function (string $attribute, mixed $value, Closure $fail) {
                    if (SecretsEnvironment::isDenied((string) $value)) {
                        $fail(__('This variable cannot be managed from the interface.'));
                    } elseif (SecretsEnvironment::isLocked((string) $value)) {
                        $fail(__('This value already exists and can only be changed in the file.'));
                    }
                },
            ],
            'customValue' => ['required', 'string', 'max:1000', 'not_regex:/[\r\n]/'],
        ], [], ['customKey' => __('Name'), 'customValue' => __('Value')]);

        $this->persist([$this->customKey => trim($this->customValue)]);
        $this->reset('customKey', 'customValue');
    }

    /**
     * @param  array<string, string>  $values
     */
    private function persist(array $values): void
    {
        try {
            SecretsEnvironment::write($values);
        } catch (RuntimeException $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return;
        }

        // Configurația din cache și workerii de coadă trebuie să vadă noile valori.
        if (app()->configurationIsCached()) {
            Artisan::call('config:clear');
        }
        Artisan::call('queue:restart');

        Log::info('Setări completate din /admin/settings', ['keys' => array_keys($values), 'user_id' => auth()->id()]);

        $this->reset('values');
        unset($this->groups);

        Flux::toast(variant: 'success', text: trans_choice(':count value saved to the secrets file.|:count values saved to the secrets file.', count($values)));
    }
}; ?>

<section class="flex w-full flex-col gap-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('Settings') }}</flux:heading>
        <flux:subheading>{{ __('Environment variables of the platform. Values that already exist are locked and masked; empty ones can be filled in here and are saved to the secrets file.') }}</flux:subheading>
    </div>

    <flux:callout icon="lock-closed" :variant="$this->writable ? 'secondary' : 'danger'" data-test="settings-file">
        <flux:callout.heading>{{ __('Secrets file') }}: <code class="font-mono text-sm">{{ $this->path }}</code></flux:callout.heading>
        <flux:callout.text>
            @if ($this->writable)
                {{ __('To change a locked value, edit this file (or the server environment) and reload the page.') }}
            @else
                {{ __('The file or its folder is not writable by the application. Values can still be read, but nothing can be saved from here.') }}
            @endif
        </flux:callout.text>
    </flux:callout>

    <form wire:submit="save" class="flex flex-col gap-6">
        @foreach ($this->groups as $groupKey => $group)
            <div class="rounded-xl border border-zinc-200 dark:border-zinc-700" data-test="settings-group-{{ $groupKey }}">
                <div class="border-b border-zinc-200 px-5 py-3 dark:border-zinc-700">
                    <flux:heading>{{ $group['label'] }}</flux:heading>
                </div>
                <div class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($group['keys'] as $key => $setting)
                        <div class="grid gap-2 px-5 py-4 md:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] md:items-center" data-test="setting-{{ $key }}">
                            <div class="min-w-0">
                                <div class="font-medium">{{ $setting['label'] }}</div>
                                <div class="font-mono text-xs text-zinc-500">{{ $key }}</div>
                            </div>
                            <div>
                                @if ($setting['locked'])
                                    <div class="flex items-center gap-3">
                                        <flux:input :value="SecretsEnvironment::mask()" readonly disabled icon="lock-closed" class="font-mono" data-test="setting-{{ $key }}-locked" />
                                        <flux:badge size="sm" :color="$setting['source'] === 'file' ? 'blue' : 'zinc'" class="shrink-0">
                                            {{ $setting['source'] === 'file' ? __('From secrets file') : __('From environment') }}
                                        </flux:badge>
                                    </div>
                                @elseif ($setting['type'] === 'select')
                                    <flux:select wire:model="values.{{ $key }}" :disabled="! $this->writable" data-test="setting-{{ $key }}-input">
                                        <flux:select.option value="">{{ __('Not set') }}</flux:select.option>
                                        @foreach ($setting['options'] as $option)
                                            <flux:select.option :value="$option">{{ $option }}</flux:select.option>
                                        @endforeach
                                    </flux:select>
                                    <flux:error name="values.{{ $key }}" />
                                @else
                                    <flux:input
                                        wire:model="values.{{ $key }}"
                                        :type="match ($setting['type']) { 'secret' => 'password', 'url' => 'url', 'email' => 'email', 'integer' => 'number', default => 'text' }"
                                        :viewable="$setting['type'] === 'secret'"
                                        :placeholder="__('Not set')"
                                        :disabled="! $this->writable"
                                        autocomplete="off"
                                        data-test="setting-{{ $key }}-input"
                                    />
                                    <flux:error name="values.{{ $key }}" />
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endforeach

        <div class="flex justify-end">
            <flux:button type="submit" variant="primary" :disabled="! $this->writable" data-test="settings-save">{{ __('Save empty values') }}</flux:button>
        </div>
    </form>

    <form wire:submit="addCustom" class="flex flex-col gap-4 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700" data-test="settings-custom">
        <div>
            <flux:heading>{{ __('Add another variable') }}</flux:heading>
            <flux:text>{{ __('Only variables that do not exist yet. Database, encryption and administrator variables are managed on the server.') }}</flux:text>
        </div>
        <div class="grid gap-3 md:grid-cols-[minmax(0,2fr)_minmax(0,3fr)_auto] md:items-start">
            <flux:input wire:model="customKey" :label="__('Name')" placeholder="MY_SERVICE_TOKEN" class="font-mono" :disabled="! $this->writable" data-test="settings-custom-key" />
            <flux:input wire:model="customValue" :label="__('Value')" type="password" viewable autocomplete="off" :disabled="! $this->writable" data-test="settings-custom-value" />
            <flux:button type="submit" class="md:mt-6" :disabled="! $this->writable" data-test="settings-custom-add">{{ __('Add') }}</flux:button>
        </div>
    </form>
</section>
