<?php

namespace App\Gdpr;

use App\Models\Resume;
use App\Models\User;
use App\Resumes\ResumeRenderer;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Arhiva ZIP cu toate datele utilizatorului (docs/PLAN.md §12, export JSON + PDF):
 *
 * - data.json: contul, companiile, tokenurile (fără valori), CV-urile cu secțiuni și traduceri, statisticile agregate;
 * - cv/*.pdf: un PDF pentru fiecare CV și fiecare limbă activată, cu datele complete (ca proprietar);
 * - photos/*.jpg: fotografiile CV-urilor, dacă există.
 *
 * Arhiva se scrie într-un fișier temporar pe discul privat; controller-ul îl șterge după descărcare.
 */
class PersonalDataArchive
{
    public function __construct(
        private readonly PersonalDataExport $export,
        private readonly ResumeRenderer $renderer,
    ) {}

    public function build(User $user): string
    {
        Storage::disk('local')->makeDirectory('gdpr-exports');

        $path = Storage::disk('local')->path('gdpr-exports/'.Str::random(40).'.zip');

        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not create the export archive.');
        }

        $data = $this->export->data($user);
        $zip->addFromString('data.json', json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        foreach (Resume::query()->where('user_id', $user->id)->orderBy('id')->get() as $resume) {
            foreach ($resume->enabled_locales ?? [$resume->default_locale] as $locale) {
                $cv = $this->renderer->viewModel($resume, $locale);
                $zip->addFromString('cv/'.$this->renderer->fileName($cv), $this->renderer->pdf($cv));
            }

            if (filled($resume->photo_path) && Storage::disk('local')->exists($resume->photo_path)) {
                $zip->addFromString('photos/'.$resume->slug.'.jpg', Storage::disk('local')->get($resume->photo_path));
            }
        }

        $zip->close();

        return $path;
    }
}
