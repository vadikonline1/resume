<?php

use App\Enums\ResumeImportSource;
use App\Enums\ResumeImportStatus;
use App\Imports\Extractors\AiExtractor;
use App\Jobs\ProcessResumeImport;
use App\Models\ResumeImport;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

new #[Title('Import a CV')] class extends Component {
    use WithFileUploads;

    /** @var TemporaryUploadedFile|null */
    public $file = null;

    public bool $useAi = false;

    public function mount(): void
    {
        $this->authorize('create', ResumeImport::class);

        // Ollama rulează local: AI-ul e bifat implicit. Furnizorii externi cer bifă explicită (GDPR).
        $this->useAi = AiExtractor::isConfigured() && ! AiExtractor::isExternal();
    }

    /**
     * @return Collection<int, ResumeImport>
     */
    #[Computed]
    public function imports(): Collection
    {
        return ResumeImport::where('user_id', Auth::id())
            ->where('status', '!=', ResumeImportStatus::Done)
            ->latest()
            ->limit(10)
            ->get();
    }

    #[Computed]
    public function remaining(): int
    {
        $used = ResumeImport::where('user_id', Auth::id())->where('created_at', '>=', now()->subDay())->count();

        return max(0, (int) config('resumes.import.daily_limit') - $used);
    }

    public function startImport(): void
    {
        $this->authorize('create', ResumeImport::class);

        if ($this->remaining < 1) {
            $this->addError('file', __('You reached the limit of :count imports per day. Try again tomorrow.', ['count' => config('resumes.import.daily_limit')]));

            return;
        }

        $this->validate([
            'file' => ['required', 'file', 'extensions:pdf,zip', 'mimes:pdf,zip', 'max:'.config('resumes.import.max_upload_kb')],
        ], [], ['file' => __('file')]);

        // Tipul real după primii octeți, nu după extensie.
        $head = (string) file_get_contents($this->file->getRealPath(), false, null, 0, 1024);
        $source = match (true) {
            str_starts_with(ltrim($head), '%PDF-') => ResumeImportSource::Pdf,
            str_starts_with($head, "PK\x03\x04") => ResumeImportSource::LinkedInZip,
            default => null,
        };

        if ($source === null) {
            $this->addError('file', __('Upload a PDF file or the ZIP archive from LinkedIn.'));

            return;
        }

        $extension = $source === ResumeImportSource::Pdf ? 'pdf' : 'zip';
        $path = $this->file->storeAs('resume-imports', Str::random(40).'.'.$extension, ResumeImport::DISK);

        $import = ResumeImport::create([
            'user_id' => Auth::id(),
            'source' => $source,
            'status' => ResumeImportStatus::Uploaded,
            'file_path' => $path,
            'original_name' => Str::limit($this->file->getClientOriginalName(), 200, ''),
            'use_ai' => $source === ResumeImportSource::Pdf && $this->useAi && AiExtractor::isConfigured(),
            'expires_at' => now()->addHours((int) config('resumes.import.draft_ttl_hours')),
        ]);

        $this->file->delete();
        $this->reset('file');

        ProcessResumeImport::dispatch($import);

        $this->redirectRoute('resumes.import.show', $import, navigate: true);
    }

    public function delete(int $id): void
    {
        $import = ResumeImport::where('user_id', Auth::id())->findOrFail($id);
        $this->authorize('delete', $import);

        $import->delete();
        unset($this->imports);

        Flux::toast(text: __('Import deleted.'));
    }
}; ?>

<section class="flex w-full max-w-4xl flex-col gap-8">
    <div>
        <flux:breadcrumbs class="mb-1">
            <flux:breadcrumbs.item :href="route('resumes.index')" wire:navigate>{{ __('My CVs') }}</flux:breadcrumbs.item>
            <flux:breadcrumbs.item>{{ __('Import') }}</flux:breadcrumbs.item>
        </flux:breadcrumbs>
        <flux:heading size="xl" level="1">{{ __('Import a CV') }}</flux:heading>
        <flux:subheading>{{ __('Start from your LinkedIn data or an existing PDF. You check every section before anything is saved.') }}</flux:subheading>
    </div>

    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
        <div class="flex min-w-0 flex-col gap-2 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <div class="flex items-center gap-2">
                <flux:icon.archive-box class="size-5 text-blue-600" />
                <flux:heading>{{ __('LinkedIn data archive (ZIP)') }}</flux:heading>
                <flux:badge size="sm" color="green">{{ __('Recommended') }}</flux:badge>
            </div>
            <flux:text>{{ __('The most complete option. On LinkedIn open Settings → Data privacy → Get a copy of your data, choose the profile data and upload the ZIP you receive by email.') }}</flux:text>
            <flux:text size="sm">{{ __('Only the profile files are read (positions, education, skills, languages, certifications...). Messages and connections are ignored.') }}</flux:text>
        </div>
        <div class="flex min-w-0 flex-col gap-2 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700">
            <div class="flex items-center gap-2">
                <flux:icon.document-text class="size-5 text-blue-600" />
                <flux:heading>{{ __('PDF') }}</flux:heading>
            </div>
            <flux:text>{{ __('A LinkedIn profile PDF (More → Save to PDF), a Europass CV (imported exactly) or any CV in Romanian, Russian or English.') }}</flux:text>
            <flux:text size="sm">{{ __('Up to :pages pages. Scanned PDFs (images without text) cannot be read.', ['pages' => config('resumes.import.max_pdf_pages')]) }}</flux:text>
        </div>
    </div>

    <form wire:submit="startImport" class="flex flex-col gap-5 rounded-xl border border-zinc-200 p-5 dark:border-zinc-700" data-test="import-form">
        <flux:field>
            <flux:label>{{ __('File') }}</flux:label>
            <input type="file" wire:model="file" accept=".pdf,.zip,application/pdf,application/zip" data-test="import-file"
                   class="block w-full min-w-0 text-sm text-zinc-700 file:me-3 file:rounded-lg file:border-0 file:bg-zinc-100 file:px-3 file:py-2 file:text-sm file:font-medium hover:file:bg-zinc-200 dark:text-zinc-300 dark:file:bg-zinc-700 dark:file:text-zinc-200">
            <flux:description>{{ __('PDF or ZIP, up to :size MB.', ['size' => round(config('resumes.import.max_upload_kb') / 1024)]) }}</flux:description>
            <div wire:loading wire:target="file" class="text-sm text-zinc-500">{{ __('Uploading...') }}</div>
            <flux:error name="file" />
        </flux:field>

        @if (AiExtractor::isConfigured())
            <div class="rounded-lg bg-zinc-50 p-4 dark:bg-zinc-900" data-test="import-ai">
                <flux:checkbox wire:model="useAi" :label="__('Use AI to recognise the sections of a PDF (:provider)', ['provider' => AiExtractor::providerName()])" data-test="import-use-ai" />
                <flux:text size="sm" class="mt-2 ms-7">
                    @if (AiExtractor::isExternal())
                        {{ __('If you tick this, the text of your PDF is sent to :provider to be processed. Without it, the built-in parser runs on this server. LinkedIn archives and Europass PDFs never use AI.', ['provider' => AiExtractor::providerName()]) }}
                    @else
                        {{ __('The AI model runs on this server; nothing is sent to third parties.') }}
                    @endif
                    {{ __('If the AI service does not respond, the built-in parser is used automatically.') }}
                </flux:text>
            </div>
        @endif

        <flux:text size="sm">
            {{ __('The uploaded file is deleted right after processing. The proposed sections are kept for 24 hours for you to review, then deleted.') }}
            {{ trans_choice('You have :count import left today.|You have :count imports left today.', $this->remaining) }}
        </flux:text>

        <div>
            <flux:button type="submit" variant="primary" icon="arrow-up-tray" wire:loading.attr="disabled" wire:target="file,startImport" data-test="import-submit">{{ __('Import') }}</flux:button>
        </div>
    </form>

    @if ($this->imports->isNotEmpty())
        <div class="flex flex-col gap-3">
            <flux:heading size="lg">{{ __('Recent imports') }}</flux:heading>
            <div class="flex flex-col divide-y divide-zinc-100 rounded-xl border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700" data-test="import-list">
                @foreach ($this->imports as $import)
                    <div class="flex items-center gap-3 p-3" wire:key="import-{{ $import->id }}" data-test="import-row">
                        <div class="min-w-0 flex-1">
                            <flux:link :href="route('resumes.import.show', $import)" wire:navigate class="block truncate text-sm font-medium">{{ $import->original_name ?: $import->source->label() }}</flux:link>
                            <flux:text size="sm">{{ $import->source->label() }} · {{ $import->created_at?->diffForHumans() }}</flux:text>
                        </div>
                        <flux:badge size="sm" :color="match ($import->status) { ResumeImportStatus::Review => 'blue', ResumeImportStatus::Failed => 'red', default => 'zinc' }">{{ $import->status->label() }}</flux:badge>
                        <flux:button size="xs" variant="ghost" icon="trash" wire:click="delete({{ $import->id }})" wire:confirm="{{ __('Delete this import?') }}" :aria-label="__('Delete')" data-test="import-delete" />
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</section>
