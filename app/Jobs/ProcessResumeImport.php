<?php

namespace App\Jobs;

use App\Enums\Locale;
use App\Enums\ResumeImportStatus;
use App\Imports\ResumeImportProcessor;
use App\Models\ResumeImport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Support\Facades\App;
use Throwable;

/**
 * Procesează un import în coadă (driver database: merge și pe shared hosting, cu cron).
 * Dacă persoana a șters importul între timp, jobul dispare fără eroare.
 */
#[DeleteWhenMissingModels]
class ProcessResumeImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 180;

    public function __construct(public ResumeImport $import) {}

    public function handle(ResumeImportProcessor $processor): void
    {
        // Mesajele (erori, avertismente) se scriu în limba persoanei, nu a workerului.
        App::setLocale($this->import->user->locale ?: Locale::default()->value);

        $processor->process($this->import);
    }

    public function failed(?Throwable $exception): void
    {
        $import = $this->import->fresh();
        if ($import === null) {
            return;
        }

        $import->deleteFile();
        $import->status = ResumeImportStatus::Failed;
        $import->error = __('The file could not be processed. Please try again or fill in the CV manually.');
        $import->save();
    }
}
