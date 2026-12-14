<?php

namespace App\Stats;

use App\Models\Resume;
use App\Models\ResumeView;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Înregistrează o deschidere a CV-ului public (docs/PLAN.md §9), respectând regulile de confidențialitate:
 *
 * - fără cookie-uri și fără IP brut: `visitor_hash` = sha256(ip | user-agent | zi | salt), cu un salt aleator
 *   nou în fiecare zi, ținut doar în cache (după două zile dispare, deci hash-urile vechi nu mai pot fi refăcute);
 * - boții (user-agent), cererile de prefetch și cele fără user-agent nu se numără;
 * - aceeași persoană pe același CV nu se numără din nou timp de 30 de minute (refresh-uri, schimbarea limbii);
 * - excluderea proprietarului se face în controller (nu se apelează pentru cine poate administra CV-ul).
 *
 * O eroare aici nu are voie să strice pagina CV-ului: se raportează și se merge mai departe.
 */
class ViewRecorder
{
    /** Fragmente de user-agent ale roboților, crawlerelor, previzualizărilor de link și uneltelor automate. */
    private const BOT_PATTERN = '/(?<!cu)bot\\b|bot\\/|crawl|spider|slurp|scrape|fetch|preview|monitor|uptime|lighthouse|pagespeed|headless|phantom|selenium|puppeteer|playwright|curl|wget|httpie|python|java\\/|okhttp|go-http|node-fetch|axios|guzzle|libwww|facebookexternalhit|whatsapp|ia_archiver|archive\\.org/i';

    public function record(Request $request, Resume $resume, string $kind, string $locale, ?int $sendId = null): ?ResumeView
    {
        try {
            if ($this->shouldSkip($request)) {
                return null;
            }

            $now = now();
            $hash = $this->visitorHash($request, $now->toDateString());

            $recent = ResumeView::query()
                ->where('resume_id', $resume->id)
                ->where('kind', $kind)
                ->where('visitor_hash', $hash)
                ->where('viewed_at', '>=', $now->copy()->subMinutes(max(0, (int) config('resumes.stats.dedupe_minutes'))))
                ->exists();

            if ($recent) {
                return null;
            }

            return ResumeView::query()->create([
                'resume_id' => $resume->id,
                'kind' => $kind,
                'viewed_at' => $now,
                'viewed_on' => $now->toDateString(),
                'locale' => $locale,
                'utm_source' => $this->utm($request, 'utm_source', lower: true),
                'utm_medium' => $this->utm($request, 'utm_medium', lower: true),
                'utm_campaign' => $this->utm($request, 'utm_campaign'),
                'utm_content' => $this->utm($request, 'utm_content'),
                'referrer_host' => $this->referrerHost($request),
                'visitor_hash' => $hash,
                'country' => $this->country($request),
                'send_id' => $sendId,
            ]);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    public static function isBot(?string $userAgent): bool
    {
        return blank($userAgent) || preg_match(self::BOT_PATTERN, (string) $userAgent) === 1;
    }

    private function shouldSkip(Request $request): bool
    {
        if (self::isBot($request->userAgent())) {
            return true;
        }

        // Prefetch/prerender din browser: nu e o vizită reală (încă).
        $purpose = strtolower((string) ($request->header('Sec-Purpose') ?? $request->header('Purpose') ?? $request->header('X-Moz') ?? ''));

        return str_contains($purpose, 'prefetch') || str_contains($purpose, 'prerender');
    }

    private function visitorHash(Request $request, string $day): string
    {
        return hash('sha256', implode('|', [(string) $request->ip(), (string) $request->userAgent(), $day, $this->dailySalt($day)]));
    }

    /**
     * Salt aleator pe zi, doar în cache (nu în baza de date), expiră după două zile.
     */
    private function dailySalt(string $day): string
    {
        return (string) Cache::remember('resume-views:salt:'.$day, now()->addDays(2), fn () => Str::random(64));
    }

    private function utm(Request $request, string $key, bool $lower = false): ?string
    {
        $value = $request->query($key);
        if (! is_string($value)) {
            return null;
        }

        // Fără caractere de control și fără spații multiple; maximum 100 de caractere.
        $value = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[\p{C}]/u', '', $value)));
        if ($value === '') {
            return null;
        }

        $value = Str::limit($value, 100, '');

        return $lower ? Str::lower($value) : $value;
    }

    /**
     * Doar domeniul site-ului de unde a venit vizitatorul (fără cale și parametri); navigarea internă nu se numără.
     */
    private function referrerHost(Request $request): ?string
    {
        $referrer = (string) $request->headers->get('referer', '');
        $host = parse_url($referrer, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return null;
        }

        $host = Str::lower($host);
        $ownHosts = [Str::lower($request->getHost()), Str::lower((string) parse_url((string) config('app.url'), PHP_URL_HOST))];
        if (in_array($host, $ownHosts, true)) {
            return null;
        }

        return Str::limit((string) preg_replace('/^www\./', '', $host), 255, '');
    }

    private function country(Request $request): ?string
    {
        $header = config('resumes.stats.country_header');
        if (blank($header)) {
            return null;
        }

        $country = strtoupper(trim((string) $request->header((string) $header)));

        // XX / T1 = necunoscut / Tor la Cloudflare.
        return preg_match('/^[A-Z]{2}$/', $country) === 1 && ! in_array($country, ['XX', 'T1'], true) ? $country : null;
    }
}
