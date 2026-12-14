<?php

namespace App\Http\Controllers;

use App\Models\Resume;
use App\Resumes\ResumeRenderer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * PDF-ul CV-ului pentru proprietar (date complete), cu șablonul ales, în limba cerută (?lang=ro|ru|en).
 * PDF-ul public, care respectă confidențialitatea, e în PublicResumeController (/{locale}/cv/{slug}/pdf).
 */
class ResumePdfController extends Controller
{
    public function __invoke(Request $request, Resume $resume, ResumeRenderer $renderer): Response
    {
        Gate::authorize('view', $resume);

        $locale = (string) $request->query('lang', $resume->default_locale);
        if (! in_array($locale, $resume->enabled_locales, true)) {
            $locale = $resume->default_locale;
        }

        $cv = $renderer->viewModel($resume, $locale);
        $disposition = $request->boolean('inline') ? 'inline' : 'attachment';

        return response($renderer->pdf($cv), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$renderer->fileName($cv).'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
