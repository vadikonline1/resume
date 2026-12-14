<?php

use App\Models\ApiRequestLog;
use App\Models\ApiToken;
use App\Models\Company;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('API')] class extends Component {
    public string $name = '';

    public bool $canRead = true;

    public bool $canWrite = true;

    public function mount(): void
    {
        if (! $this->company) {
            $this->redirectRoute('company.profile', navigate: true);

            return;
        }

        $this->authorize('manageApiTokens', $this->company);
    }

    #[Computed]
    public function company(): ?Company
    {
        return Auth::user()->company();
    }

    /**
     * @return Collection<int, ApiToken>
     */
    #[Computed]
    public function tokens(): Collection
    {
        return ApiToken::query()->where('company_id', $this->company?->id)->latest('id')->get();
    }

    /**
     * @return Collection<int, ApiRequestLog>
     */
    #[Computed]
    public function recentRequests(): Collection
    {
        return ApiRequestLog::query()->where('company_id', $this->company?->id)->latest('id')->limit(20)->get();
    }

    /**
     * Tokenul se arată o singură dată: e pus în sesiune pentru randarea din aceeași cerere și scos imediat.
     */
    public function createToken(): void
    {
        $this->authorize('manageApiTokens', $this->company);

        $this->validate([
            'name' => ['required', 'string', 'max:60'],
        ], [], ['name' => __('name')]);

        $abilities = array_values(array_filter([
            $this->canRead ? 'jobs:read' : null,
            $this->canWrite ? 'jobs:write' : null,
        ]));

        if ($abilities === []) {
            $this->addError('canRead', __('Choose at least one permission.'));

            return;
        }

        $created = Auth::user()->createToken($this->name, $abilities);
        $created->accessToken->forceFill(['company_id' => $this->company->id])->save();

        session()->flash('api_token_plain', $created->plainTextToken);

        $this->reset('name');
        $this->canRead = true;
        $this->canWrite = true;
        unset($this->tokens);

        Flux::toast(variant: 'success', text: __('Token created. Copy it now: it will not be shown again.'));
    }

    public function revoke(int $tokenId): void
    {
        $this->authorize('manageApiTokens', $this->company);

        ApiToken::query()
            ->where('company_id', $this->company->id)
            ->whereKey($tokenId)
            ->firstOrFail()
            ->delete();

        unset($this->tokens);

        Flux::toast(text: __('Token revoked.'));
    }

    /**
     * @return array<string, mixed>
     */
    public function with(): array
    {
        return [
            'plainToken' => session()->pull('api_token_plain'),
        ];
    }
}; ?>

<section class="flex w-full max-w-4xl flex-col gap-8">
    <div>
        <flux:heading size="xl" level="1">{{ __('API') }}</flux:heading>
        <flux:subheading>
            {{ __('Publish job postings for :company from your own systems.', ['company' => $this->company?->name]) }}
            <a href="{{ url('docs/api') }}" class="underline" target="_blank" rel="noopener" data-test="api-docs-link">{{ __('API documentation') }}</a>
        </flux:subheading>
    </div>

    @if ($plainToken)
        <div class="flex flex-col gap-3 rounded-xl border border-amber-300 bg-amber-50 p-5 dark:border-amber-700 dark:bg-amber-950/40" data-test="api-token-plain">
            <flux:heading>{{ __('Your new token') }}</flux:heading>
            <flux:text>{{ __('Copy it now. For security, it will not be shown again.') }}</flux:text>
            <flux:input :value="$plainToken" readonly class="font-mono" onclick="this.select()" data-test="api-token-value" />
        </div>
    @endif

    <div class="flex flex-col gap-4 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
        <div>
            <flux:heading>{{ __('Create a token') }}</flux:heading>
            <flux:text>{{ __('Use the token as a Bearer header. It works only for the job postings of this company, and only while you remain a member.') }}</flux:text>
        </div>
        <form wire:submit="createToken" class="flex flex-col gap-4">
            <flux:input wire:model="name" :label="__('Token name')" :placeholder="__('e.g. Production ATS')" maxlength="60" required data-test="token-name" />
            <div class="flex flex-col gap-2">
                <flux:checkbox wire:model="canRead" value="jobs:read" :label="__('Read job postings (jobs:read)')" data-test="token-ability-read" />
                <flux:checkbox wire:model="canWrite" value="jobs:write" :label="__('Create, update, close and delete job postings (jobs:write)')" data-test="token-ability-write" />
                @error('canRead')
                    <flux:error name="canRead" />
                @enderror
            </div>
            <div>
                <flux:button type="submit" variant="primary" icon="key" data-test="token-create">{{ __('Create token') }}</flux:button>
            </div>
        </form>
    </div>

    <div class="flex flex-col gap-3">
        <flux:heading>{{ __('Tokens') }}</flux:heading>
        @if ($this->tokens->isEmpty())
            <flux:text>{{ __('No tokens yet.') }}</flux:text>
        @else
            <flux:table data-test="api-tokens-table">
                <flux:table.columns>
                    <flux:table.column>{{ __('Name') }}</flux:table.column>
                    <flux:table.column>{{ __('Permissions') }}</flux:table.column>
                    <flux:table.column>{{ __('Last used') }}</flux:table.column>
                    <flux:table.column></flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->tokens as $token)
                        <flux:table.row :key="$token->id">
                            <flux:table.cell variant="strong">{{ $token->name }}</flux:table.cell>
                            <flux:table.cell>
                                <div class="flex flex-wrap gap-1">
                                    @foreach ($token->abilities as $ability)
                                        <flux:badge size="sm" color="zinc">{{ $ability }}</flux:badge>
                                    @endforeach
                                </div>
                            </flux:table.cell>
                            <flux:table.cell>{{ $token->last_used_at?->diffForHumans() ?? __('Never') }}</flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:button size="sm" variant="danger" icon="trash" wire:click="revoke({{ $token->id }})" wire:confirm="{{ __('Revoke this token? Integrations using it will stop working.') }}" data-test="token-revoke">{{ __('Revoke') }}</flux:button>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </div>

    <div class="flex flex-col gap-3">
        <flux:heading>{{ __('Recent API requests') }}</flux:heading>
        @if ($this->recentRequests->isEmpty())
            <flux:text>{{ __('No requests yet.') }}</flux:text>
        @else
            <flux:table data-test="api-requests-table">
                <flux:table.columns>
                    <flux:table.column>{{ __('When') }}</flux:table.column>
                    <flux:table.column>{{ __('Request') }}</flux:table.column>
                    <flux:table.column>{{ __('Status') }}</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($this->recentRequests as $log)
                        <flux:table.row :key="$log->id">
                            <flux:table.cell>{{ $log->created_at->diffForHumans() }}</flux:table.cell>
                            <flux:table.cell class="font-mono text-xs">{{ $log->method }} {{ $log->path }}</flux:table.cell>
                            <flux:table.cell>
                                <flux:badge size="sm" :color="$log->status < 400 ? 'green' : ($log->status < 500 ? 'amber' : 'red')">{{ $log->status }}</flux:badge>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        @endif
    </div>
</section>
