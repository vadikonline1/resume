<?php

namespace App\Http\Controllers;

use App\Enums\Locale;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Politica de confidențialitate și termenii de utilizare (docs/PLAN.md §12).
 *
 * Textele sunt șabloane Markdown editabile în resources/legal/{limba}/{document}.md. Dacă lipsește
 * traducerea într-o limbă, se afișează varianta în engleză. Marcajele {operator}, {contact} și {app}
 * se înlocuiesc cu valorile din config/legal.php și din .env.
 */
class LegalController extends Controller
{
    // Limba vine din SetLocale (prefixul /{locale}); acel middleware scoate parametrul din rută.
    public function privacy(): View
    {
        return $this->show(app()->getLocale(), 'privacy');
    }

    public function terms(): View
    {
        return $this->show(app()->getLocale(), 'terms');
    }

    private function show(string $locale, string $document): View
    {
        $locale = in_array($locale, Locale::values(), true) ? $locale : Locale::default()->value;
        $path = resource_path("legal/{$locale}/{$document}.md");

        if (! File::exists($path)) {
            $locale = 'en';
            $path = resource_path("legal/{$locale}/{$document}.md");
        }

        $markdown = strtr(File::get($path), [
            '{operator}' => (string) config('legal.operator'),
            '{contact}' => (string) (config('legal.contact_email') ?: '—'),
            '{app}' => (string) config('app.name'),
            '{days}' => (string) config('gdpr.account_purge_after_days'),
        ]);

        return view('legal.document', [
            'title' => $this->title($document),
            'locale' => $locale,
            'content' => Str::markdown($markdown, ['html_input' => 'escape', 'allow_unsafe_links' => false]),
            'updatedAt' => File::lastModified($path),
            'otherDocument' => $document === 'privacy' ? 'terms' : 'privacy',
        ]);
    }

    private function title(string $document): string
    {
        return $document === 'privacy' ? __('Privacy policy') : __('Terms of use');
    }
}
