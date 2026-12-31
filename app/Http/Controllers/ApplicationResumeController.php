<?php

namespace App\Http\Controllers;

use App\Applications\ApplicationTimeline;
use App\Models\JobApplication;
use App\Models\Resume;
use App\Models\ResumeView;
use App\Resumes\ResumeRenderer;
use App\Resumes\ResumeViewModel;
use App\Stats\ViewRecorder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CV-ul primit la o candidatură, văzut de companie (docs/PLAN.md §14A). Merge și dacă CV-ul e privat pe web:
 * candidatul l-a trimis chiar acestei companii. Accesul se închide când candidatura e retrasă.
 */
class ApplicationResumeController extends Controller
{
    public function __construct(
        private readonly ResumeRenderer $renderer,
        private readonly ViewRecorder $views,
        private readonly ApplicationTimeline $timeline,
    ) {}

    public function show(Request $request, JobApplication $application): Response
    {
        $resume = $this->resume($application);
        $cv = $this->viewModel($request, $resume);
        $photoUrl = $cv->photoPath ? route('company.applications.photo', $application) : null;

        $this->record($request, $application, $resume, ResumeView::KIND_PAGE, $cv->locale);

        return $this->headers(response()->view('company.application-cv', [
            'application' => $application,
            'resume' => $resume,
            'cv' => $cv,
            'html' => $this->renderer->html($cv, $photoUrl),
        ]));
    }

    public function pdf(Request $request, JobApplication $application): Response
    {
        $resume = $this->resume($application);
        $cv = $this->viewModel($request, $resume);

        $this->record($request, $application, $resume, ResumeView::KIND_PDF, $cv->locale);

        return $this->headers(response($this->renderer->pdf($cv), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$this->renderer->fileName($cv).'"',
        ]));
    }

    public function photo(JobApplication $application): StreamedResponse
    {
        $path = $this->resume($application)->photo_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, 'photo.jpg', [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function resume(JobApplication $application): Resume
    {
        // Anunțul șters nu mai are pagină de candidaturi, deci nici CV-urile lui nu se mai deschid.
        abort_if($application->job()->doesntExist(), 404);
        Gate::authorize('viewResume', $application);
        abort_if($application->resume === null, 404);

        return $application->resume;
    }

    private function viewModel(Request $request, Resume $resume): ResumeViewModel
    {
        $locale = (string) $request->query('lang', app()->getLocale());

        return $this->renderer->viewModel($resume, $resume->publicLocale($locale), privacy: $resume->applicationPrivacy());
    }

    /**
     * Deschiderea intră în statisticile CV-ului și în cronologia candidaturii, cu sursa pusă de server, nu din URL.
     */
    private function record(Request $request, JobApplication $application, Resume $resume, string $kind, string $locale): void
    {
        $request->query->add([
            'utm_source' => 'platform',
            'utm_medium' => 'job',
            'utm_campaign' => 'job-'.$application->job_post_id,
            'utm_content' => $application->tracking_token,
        ]);

        if ($this->views->record($request, $resume, $kind, $locale) !== null) {
            $this->timeline->opened($resume, $request, null);
        }
    }

    private function headers(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }
}
