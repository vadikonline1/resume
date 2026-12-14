<?php

use App\Models\Resume;
use App\Models\ResumeView;
use App\Models\User;
use App\Stats\ViewRecorder;
use Illuminate\Testing\TestResponse;

const BROWSER_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Safari/537.36';

function trackedResume(string $mode = 'public', array $locales = ['ro']): Resume
{
    return Resume::factory()->published($mode)->initialized()->create(['enabled_locales' => $locales]);
}

function openCv(Resume $resume, string $query = '', array $headers = [], string $locale = 'ro', string $ip = '10.0.0.1'): TestResponse
{
    return test()
        ->withServerVariables(['REMOTE_ADDR' => $ip])
        ->withHeaders(['User-Agent' => BROWSER_UA] + $headers)
        ->get("/{$locale}/cv/{$resume->slug}".($query !== '' ? '?'.$query : ''));
}

test('a visitor opening a public CV records a view with utm parameters, referrer and locale', function () {
    $resume = trackedResume();

    openCv($resume, 'utm_source=LinkedIn&utm_medium=Social&utm_campaign=Spring 2026&utm_content=post-1', ['Referer' => 'https://www.linkedin.com/feed/?x=secret'])
        ->assertOk();

    $view = ResumeView::sole();
    expect($view->resume_id)->toBe($resume->id)
        ->and($view->kind)->toBe('page')
        ->and($view->locale)->toBe('ro')
        ->and($view->utm_source)->toBe('linkedin')
        ->and($view->utm_medium)->toBe('social')
        ->and($view->utm_campaign)->toBe('Spring 2026')
        ->and($view->utm_content)->toBe('post-1')
        ->and($view->referrer_host)->toBe('linkedin.com')
        ->and($view->viewed_on)->toBe(today()->toDateString())
        ->and($view->visitor_hash)->toMatch('/^[0-9a-f]{64}$/')
        ->and($view->country)->toBeNull();
});

test('the raw IP address and user agent are never stored', function () {
    $resume = trackedResume();

    openCv($resume, ip: '203.0.113.77')->assertOk();

    $row = json_encode(ResumeView::sole()->getAttributes());
    expect($row)->not->toContain('203.0.113.77')
        ->and($row)->not->toContain('Chrome/140')
        ->and(ResumeView::sole()->visitor_hash)->not->toBe(hash('sha256', '203.0.113.77'));
});

test('a link_only CV is tracked too, a private one is not visible', function () {
    $linkOnly = trackedResume('link_only');
    openCv($linkOnly)->assertOk();
    expect(ResumeView::count())->toBe(1);

    $private = trackedResume('private');
    openCv($private)->assertNotFound();
    expect(ResumeView::count())->toBe(1);
});

test('repeated views by the same visitor within 30 minutes are counted once', function () {
    $resume = trackedResume();

    openCv($resume)->assertOk();
    openCv($resume)->assertOk();
    $this->travel(29)->minutes();
    openCv($resume)->assertOk();
    expect(ResumeView::count())->toBe(1);

    // După 30 de minute de la ultima vizită înregistrată, o nouă deschidere se numără.
    $this->travel(2)->minutes();
    openCv($resume)->assertOk();
    expect(ResumeView::count())->toBe(2);
});

test('different visitors are counted separately', function () {
    $resume = trackedResume();

    openCv($resume, ip: '10.0.0.1')->assertOk();
    openCv($resume, ip: '10.0.0.2')->assertOk();

    expect(ResumeView::count())->toBe(2)
        ->and(ResumeView::distinct()->count('visitor_hash'))->toBe(2);
});

test('the visitor hash changes from one day to the next', function () {
    $resume = trackedResume();

    openCv($resume)->assertOk();
    $this->travel(1)->days();
    openCv($resume)->assertOk();

    expect(ResumeView::count())->toBe(2)
        ->and(ResumeView::distinct()->count('visitor_hash'))->toBe(2);
});

test('the owner and the admin are not counted', function () {
    $resume = trackedResume();

    $this->actingAs($resume->user);
    openCv($resume)->assertOk();
    $this->get("/ro/cv/{$resume->slug}/pdf")->assertOk();

    $this->actingAs(User::factory()->admin()->create());
    openCv($resume)->assertOk();

    expect(ResumeView::count())->toBe(0);
});

test('another logged-in user is counted like a visitor', function () {
    $resume = trackedResume();

    $this->actingAs(User::factory()->create());
    openCv($resume)->assertOk();

    expect(ResumeView::count())->toBe(1);
});

test('bots, link previews, missing user agents and prefetch requests are not counted', function (array $headers) {
    $resume = trackedResume();

    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.9'])
        ->withHeaders($headers)
        ->get("/ro/cv/{$resume->slug}")
        ->assertOk();

    expect(ResumeView::count())->toBe(0);
})->with([
    'googlebot' => [['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)']],
    'linkedin bot' => [['User-Agent' => 'LinkedInBot/1.0 (compatible; Mozilla/5.0; Apache-HttpClient +http://www.linkedin.com)']],
    'facebook preview' => [['User-Agent' => 'facebookexternalhit/1.1']],
    'whatsapp preview' => [['User-Agent' => 'WhatsApp/2.23.20.0']],
    'curl' => [['User-Agent' => 'curl/8.5.0']],
    'headless chrome' => [['User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/140.0 Safari/537.36']],
    'empty user agent' => [['User-Agent' => '']],
    'prefetch' => [['User-Agent' => BROWSER_UA, 'Sec-Purpose' => 'prefetch']],
]);

test('real browsers are not mistaken for bots', function (string $ua) {
    expect(ViewRecorder::isBot($ua))->toBeFalse();
})->with([
    BROWSER_UA,
    'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1',
    'Mozilla/5.0 (Linux; Android 14; CUBOT X30) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/140.0 Mobile Safari/537.36',
    'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:140.0) Gecko/20100101 Firefox/140.0',
]);

test('the public PDF is counted separately from the page', function () {
    $resume = trackedResume();

    openCv($resume)->assertOk();
    $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
        ->withHeaders(['User-Agent' => BROWSER_UA])
        ->get("/ro/cv/{$resume->slug}/pdf")
        ->assertOk();

    expect(ResumeView::where('kind', 'page')->count())->toBe(1)
        ->and(ResumeView::where('kind', 'pdf')->count())->toBe(1);
});

test('internal navigation is not stored as a referrer and the language is recorded', function () {
    $resume = trackedResume(locales: ['ro', 'en']);

    openCv($resume, headers: ['Referer' => url('/ro/cv/'.$resume->slug)], locale: 'en')->assertOk();

    $view = ResumeView::sole();
    expect($view->referrer_host)->toBeNull()
        ->and($view->locale)->toBe('en');
});

test('utm values are trimmed and limited to 100 characters, arrays are ignored', function () {
    $resume = trackedResume();

    openCv($resume, 'utm_source='.str_repeat('a', 150).'&utm_medium[]=x&utm_campaign=%20%20')->assertOk();

    $view = ResumeView::sole();
    expect(strlen((string) $view->utm_source))->toBe(100)
        ->and($view->utm_medium)->toBeNull()
        ->and($view->utm_campaign)->toBeNull();
});

test('the country comes from a configured proxy header only', function () {
    $resume = trackedResume();

    openCv($resume, headers: ['CF-IPCountry' => 'md'], ip: '10.0.0.1')->assertOk();
    expect(ResumeView::sole()->country)->toBeNull();

    config(['resumes.stats.country_header' => 'CF-IPCountry']);
    openCv($resume, headers: ['CF-IPCountry' => 'md'], ip: '10.0.0.2')->assertOk();
    openCv($resume, headers: ['CF-IPCountry' => 'XX'], ip: '10.0.0.3')->assertOk();

    expect(ResumeView::pluck('country')->all())->toEqual([null, 'MD', null]);
});

test('utm parameters survive the redirects to the CV language', function () {
    $resume = trackedResume();

    $this->withHeaders(['User-Agent' => BROWSER_UA])
        ->get("/cv/{$resume->slug}?utm_source=mail&utm_medium=email&other=1")
        ->assertRedirect("/ro/cv/{$resume->slug}?utm_source=mail&utm_medium=email");

    $this->withHeaders(['User-Agent' => BROWSER_UA])
        ->get("/en/cv/{$resume->slug}?utm_source=mail")
        ->assertRedirect("/ro/cv/{$resume->slug}?utm_source=mail");

    expect(ResumeView::count())->toBe(0);
});

test('a tracking failure does not break the public page', function () {
    $resume = trackedResume();
    ResumeView::creating(fn () => throw new RuntimeException('database down'));

    openCv($resume)->assertOk();

    expect(ResumeView::count())->toBe(0);
});

test('views are deleted with the CV', function () {
    $resume = trackedResume();
    openCv($resume)->assertOk();

    $resume->forceDelete();

    expect(ResumeView::count())->toBe(0);
});
