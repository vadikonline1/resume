<?php

namespace App\Http\Controllers;

use App\Applications\ApplicationTimeline;
use App\Http\Requests\ResumeContactRequest;
use App\Models\Resume;
use App\Models\ResumeSend;
use App\Models\ResumeView;
use App\Notifications\ResumeContactMessage;
use App\Resumes\ResumeRenderer;
use App\Stats\ViewRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pagina publică a CV-ului (docs/PLAN.md §6): /{locale}/cv/{slug}, PDF-ul public, fotografia și formularul „Contactează”.
 *
 * - „public” și „link_only” se văd de oricine are linkul; „private” dă 404 (doar proprietarul și adminul îl văd).
 * - Datele ascunse nu ajung în HTML/PDF: ResumeViewModel primește setările de confidențialitate și le omite.
 * - Proprietarul vede implicit varianta pentru vizitatori; cu ?full=1 vede varianta completă.
 * - Fiecare deschidere de către un vizitator (nu proprietarul sau adminul) se înregistrează în statistici (docs/PLAN.md §9).
 */
class PublicResumeController extends Controller
{
    public function __construct(
        private readonly ResumeRenderer $renderer,
        private readonly ViewRecorder $views,
        private readonly ApplicationTimeline $timeline,
    ) {}

    public function redirect(Request $request, string $slug): RedirectResponse
    {
        $resume = $this->find($slug);

        // Parametrii utm_* (și ceilalți) se păstrează, ca vizita să fie atribuită sursei corecte.
        return redirect()->route('resumes.public', ['locale' => $resume->default_locale, 'slug' => $resume->slug] + $this->trackingQuery($request));
    }

    public function show(Request $request, string $slug): Response|RedirectResponse
    {
        $resume = $this->find($slug);
        $canManage = $this->canManage($request, $resume);

        $locale = App::getLocale();
        if ($resume->publicLocale($locale) !== $locale) {
            return redirect()->route('resumes.public', ['locale' => $resume->default_locale, 'slug' => $resume->slug] + $this->trackingQuery($request));
        }

        $full = $canManage && $request->boolean('full');
        $cv = $this->renderer->viewModel($resume, $locale, privacy: $full ? null : $resume->privacySettings());
        $photoUrl = $cv->photoPath ? route('resumes.public.photo', ['slug' => $resume->slug, 'v' => substr(md5((string) $resume->photo_path), 0, 8)]) : null;
        $indexable = $resume->isIndexable() && ! $full;

        $response = response()->view('resumes.public', [
            'resume' => $resume,
            'cv' => $cv,
            'html' => $this->renderer->html($cv, $photoUrl),
            'canManage' => $canManage,
            'full' => $full,
            'indexable' => $indexable,
            'contactAvailable' => $this->contactAvailable($resume),
        ]);

        if (! $canManage) {
            $sendId = $this->sendIdFor($request, $resume);

            // Cronologia aplicării se scrie doar pentru deschiderile numărate (fără boți și fără dublări).
            if ($this->views->record($request, $resume, ResumeView::KIND_PAGE, $locale, $sendId) !== null) {
                $this->timeline->opened($resume, $request, $sendId);
            }
        }

        return $this->privateHeaders($response, $indexable);
    }

    public function pdf(Request $request, string $slug): Response|RedirectResponse
    {
        $resume = $this->find($slug);
        $canManage = $this->canManage($request, $resume);

        $locale = App::getLocale();
        if ($resume->publicLocale($locale) !== $locale) {
            return redirect()->route('resumes.public.pdf', ['locale' => $resume->default_locale, 'slug' => $resume->slug]);
        }

        $full = $canManage && $request->boolean('full');
        $cv = $this->renderer->viewModel($resume, $locale, privacy: $full ? null : $resume->privacySettings());
        $disposition = $request->boolean('download') ? 'attachment' : 'inline';

        $response = response($this->renderer->pdf($cv), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition.'; filename="'.$this->renderer->fileName($cv).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);

        if (! $canManage) {
            $this->views->record($request, $resume, ResumeView::KIND_PDF, $locale, $this->sendIdFor($request, $resume));
        }

        return $this->privateHeaders($response, $resume->isIndexable() && ! $full);
    }

    public function photo(Request $request, string $slug): StreamedResponse
    {
        $resume = $this->find($slug);
        $canManage = $this->canManage($request, $resume);

        abort_unless($canManage || $resume->shows('show_photo'), 404);
        abort_unless($resume->photo_path && Storage::disk('local')->exists($resume->photo_path), 404);

        return Storage::disk('local')->response($resume->photo_path, 'photo.jpg', [
            'Content-Type' => 'image/jpeg',
            // „private”: proxy-urile nu păstrează fotografia; dacă persoana o ascunde, linkul nu mai merge.
            'Cache-Control' => 'private, max-age=3600',
            'X-Robots-Tag' => 'noindex',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function contact(ResumeContactRequest $request, string $slug): RedirectResponse
    {
        $resume = $this->find($slug);
        abort_unless($resume->isVisibleToVisitors() && $this->contactAvailable($resume), 404);

        $back = route('resumes.public', ['locale' => $resume->publicLocale(App::getLocale()), 'slug' => $resume->slug]).'#contact';

        // Câmpul capcană completat = robot: răspundem la fel, fără să trimitem nimic.
        if (! $request->filled('website')) {
            $owner = $resume->user;
            $owner->notify((new ResumeContactMessage(
                resume: $resume,
                senderName: (string) $request->validated('name'),
                senderEmail: (string) $request->validated('email'),
                body: (string) $request->validated('message'),
            ))->locale($owner->locale ?: $resume->default_locale));
        }

        return redirect()->to($back)->with('contact-sent', true);
    }

    /**
     * CV-ul după slug; 404 dacă nu există, e șters sau nu e vizibil pentru cel care îl cere.
     */
    private function find(string $slug): Resume
    {
        $resume = Resume::query()->where('slug', $slug)->with('user')->first();
        abort_if($resume === null, 404);

        if (! $resume->isVisibleToVisitors() && ! $this->canManage(request(), $resume)) {
            abort(404);
        }

        return $resume;
    }

    /**
     * Proprietarul (și adminul, pentru moderare) văd CV-ul indiferent de mod și pot cere varianta completă.
     */
    private function canManage(Request $request, Resume $resume): bool
    {
        $user = $request->user();

        return $user !== null && Gate::forUser($user)->allows('view', $resume);
    }

    /**
     * Deschiderea venită din emailul de trimitere (utm_content = tracking token, docs/PLAN.md §8) se leagă de trimitere.
     */
    private function sendIdFor(Request $request, Resume $resume): ?int
    {
        return ResumeSend::idForToken($resume, $request->query('utm_content'));
    }

    /**
     * Parametrii utm_* din cerere, de păstrat la redirect.
     *
     * @return array<string, string>
     */
    private function trackingQuery(Request $request): array
    {
        return array_filter(
            $request->only(['utm_source', 'utm_medium', 'utm_campaign', 'utm_content']),
            fn ($value) => is_string($value) && $value !== '',
        );
    }

    /**
     * Butonul „Contactează” apare când emailul e ascuns: vizitatorul scrie prin formular, fără să vadă adresa.
     */
    private function contactAvailable(Resume $resume): bool
    {
        return ! $resume->shows('show_email');
    }

    /**
     * @template T of \Symfony\Component\HttpFoundation\Response
     *
     * @param  T  $response
     * @return T
     */
    private function privateHeaders($response, bool $indexable)
    {
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        if (! $indexable) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
