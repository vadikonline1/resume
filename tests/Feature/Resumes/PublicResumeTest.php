<?php

use App\Models\Resume;
use App\Models\User;
use App\Notifications\ResumeContactMessage;
use Database\Seeders\DemoResumeSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Smalot\PdfParser\Parser;

/**
 * CV demo (RO + EN + RU) cu date sensibile completate, în modul și cu setările date.
 *
 * @param  array<string, mixed>  $privacy
 */
function publicResume(string $mode = 'public', array $privacy = []): Resume
{
    $user = User::factory()->create(['name' => 'Ion Popescu', 'email' => 'account-'.Str::lower(Str::random(8)).'@example.com', 'locale' => 'ro']);
    (new DemoResumeSeeder)->run($user);

    $resume = $user->resumes()->firstOrFail();
    $resume->personal->update([
        'first_name' => 'Ion',
        'last_name' => 'Popescu',
        'email' => 'secret-mail@example.com',
        'phone' => '+373 60 123 456',
        'address' => 'Strada Secretă 7',
        'birth_date' => '1990-01-02',
    ]);
    $resume->update(['privacy' => array_merge(Resume::defaultPrivacy(), ['mode' => $mode], $privacy)]);

    return $resume->fresh();
}

function publicUrl(Resume $resume, string $locale = 'ro', string $suffix = ''): string
{
    return "/{$locale}/cv/{$resume->slug}{$suffix}";
}

function publicPdfText(string $pdf): string
{
    return (new Parser)->parseContent($pdf)->getText();
}

/** Valorile care nu au voie să apară când sunt ascunse. */
dataset('hidden values', [
    'email' => 'secret-mail@example.com',
    'phone' => '+373 60 123 456',
    'address' => 'Strada Secretă',
    'birth date' => '1990-01-02',
]);

// ---- Moduri de vizibilitate ----

test('a public CV is visible to guests in its language', function () {
    $resume = publicResume();

    $this->get(publicUrl($resume))
        ->assertOk()
        ->assertSee('<html lang="ro"', false)
        ->assertSee('Ion Popescu')
        ->assertSee('Dezvoltator PHP / Laravel')
        ->assertSee('Experiență profesională');

    $this->get(publicUrl($resume, 'ru'))
        ->assertOk()
        ->assertSee('<html lang="ru"', false)
        ->assertSee('Разработчик PHP / Laravel')
        ->assertSee('Опыт работы');
});

test('link-only CVs open with the link but are never indexed', function () {
    $resume = publicResume('link_only', ['hide_in_search' => false]);

    $this->get(publicUrl($resume))
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('<meta name="robots" content="noindex, nofollow" />', false)
        ->assertSee('Ion Popescu');
});

test('public CVs are indexable only when the person allows search engines', function () {
    $hidden = publicResume('public', ['hide_in_search' => true]);
    $this->get(publicUrl($hidden))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    $indexed = publicResume('public', ['hide_in_search' => false]);
    $this->get(publicUrl($indexed))
        ->assertOk()
        ->assertHeaderMissing('X-Robots-Tag')
        ->assertSee('<meta name="robots" content="index, follow" />', false);
});

test('private CVs are not found for guests and other users', function () {
    $resume = publicResume('private');

    $this->get(publicUrl($resume))->assertNotFound();
    $this->get(publicUrl($resume, 'ro', '/pdf'))->assertNotFound();
    $this->get("/cv/{$resume->slug}/photo")->assertNotFound();

    $this->actingAs(User::factory()->create())
        ->get(publicUrl($resume))
        ->assertNotFound();
});

test('the owner can open a private CV and is told that nobody else can', function () {
    $resume = publicResume('private');

    $this->actingAs($resume->user)
        ->get(publicUrl($resume))
        ->assertOk()
        ->assertSee('data-test="owner-bar"', false)
        ->assertSee('Doar tu vezi această pagină.')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

test('unknown, deleted and suspended CVs are not found', function () {
    $this->get('/ro/cv/does-not-exist')->assertNotFound();

    $deleted = publicResume();
    $deleted->delete();
    $this->get(publicUrl($deleted))->assertNotFound();

    $suspended = publicResume();
    $suspended->user->forceFill(['suspended_at' => now()])->save();
    $this->get(publicUrl($suspended))->assertNotFound();
});

test('a language the CV does not have redirects to the main language', function () {
    $resume = publicResume();
    $resume->update(['enabled_locales' => ['ro', 'en']]);

    $this->get(publicUrl($resume, 'ru'))->assertRedirect(publicUrl($resume, 'ro'));
    $this->get(publicUrl($resume, 'ru', '/pdf'))->assertRedirect(publicUrl($resume, 'ro', '/pdf'));
});

test('the address without a language redirects to the main language', function () {
    $resume = publicResume();

    $this->get("/cv/{$resume->slug}")->assertRedirect(publicUrl($resume, 'ro'));
});

test('unsupported language prefixes are not found', function () {
    $this->get('/de/cv/'.publicResume()->slug)->assertNotFound();
});

// ---- Câmpuri ascunse ----

test('hidden personal data is not in the public page at all', function (string $value) {
    $resume = publicResume();

    $this->get(publicUrl($resume))
        ->assertOk()
        ->assertDontSee($value, false)
        // Nici emailul contului nu apare (formularul de contact nu îl expune).
        ->assertDontSee($resume->user->email, false);
})->with('hidden values');

test('hidden personal data is not in the public PDF', function (string $value) {
    $resume = publicResume();

    $response = $this->get(publicUrl($resume, 'ro', '/pdf'))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $text = publicPdfText((string) $response->getContent());

    expect($text)->toContain('Ion Popescu')->not->toContain($value);
})->with('hidden values');

test('visible personal data is shown when the person allows it', function () {
    $resume = publicResume('public', [
        'show_email' => true, 'show_phone' => true, 'show_address' => true, 'show_birth_date' => true,
    ]);

    $this->get(publicUrl($resume))
        ->assertOk()
        ->assertSee('secret-mail@example.com')
        ->assertSee('+373 60 123 456')
        ->assertSee('Strada Secretă 7')
        ->assertSee('1990-01-02');

    $text = publicPdfText((string) $this->get(publicUrl($resume, 'ro', '/pdf'))->getContent());
    expect($text)->toContain('secret-mail@example.com')->toContain('Strada Secretă 7');
});

test('a hidden last name shows only the initial, in the page, title and PDF', function () {
    $resume = publicResume('public', ['show_last_name' => false]);

    $this->get(publicUrl($resume))
        ->assertOk()
        ->assertSee('Ion P.')
        ->assertDontSee('Popescu');

    $text = publicPdfText((string) $this->get(publicUrl($resume, 'ro', '/pdf'))->getContent());
    expect($text)->toContain('Ion P.')->not->toContain('Popescu');
});

test('the owner sees the visitor version by default and the full version on request', function () {
    $resume = publicResume();

    $this->actingAs($resume->user)
        ->get(publicUrl($resume))
        ->assertOk()
        ->assertSee('Așa îți văd vizitatorii CV-ul.')
        ->assertDontSee('secret-mail@example.com');

    $this->actingAs($resume->user)
        ->get(publicUrl($resume, 'ro', '?full=1'))
        ->assertOk()
        ->assertSee('secret-mail@example.com')
        ->assertSee('Strada Secretă 7')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    $text = publicPdfText((string) $this->actingAs($resume->user)->get(publicUrl($resume, 'ro', '/pdf?full=1'))->getContent());
    expect($text)->toContain('secret-mail@example.com');
});

test('visitors cannot ask for the full version', function () {
    $resume = publicResume();

    $this->get(publicUrl($resume, 'ro', '?full=1'))->assertOk()->assertDontSee('secret-mail@example.com');
    $this->actingAs(User::factory()->create())->get(publicUrl($resume, 'ro', '?full=1'))->assertOk()->assertDontSee('secret-mail@example.com');

    $text = publicPdfText((string) $this->get(publicUrl($resume, 'ro', '/pdf?full=1'))->getContent());
    expect($text)->not->toContain('secret-mail@example.com');
});

// ---- Fotografie ----

test('the photo is public only when the person shows it', function () {
    Storage::fake('local');
    Storage::disk('local')->put('resume-photos/me.jpg', 'jpeg-bytes');

    $shown = publicResume('public', ['show_photo' => true]);
    $shown->forceFill(['photo_path' => 'resume-photos/me.jpg'])->save();

    $this->get(publicUrl($shown))->assertOk()->assertSee("/cv/{$shown->slug}/photo", false);
    $this->get("/cv/{$shown->slug}/photo")->assertOk()->assertHeader('Content-Type', 'image/jpeg');

    $hidden = publicResume('public', ['show_photo' => false]);
    $hidden->forceFill(['photo_path' => 'resume-photos/me.jpg'])->save();

    $this->get(publicUrl($hidden))->assertOk()->assertDontSee('/photo', false);
    $this->get("/cv/{$hidden->slug}/photo")->assertNotFound();
    $this->actingAs($hidden->user)->get("/cv/{$hidden->slug}/photo")->assertOk();
});

// ---- SEO: hreflang ----

test('the page links its language versions with hreflang', function () {
    $resume = publicResume();
    $resume->update(['enabled_locales' => ['ro', 'en']]);

    $this->get(publicUrl($resume, 'en'))
        ->assertOk()
        ->assertSee('<link rel="alternate" hreflang="ro" href="'.url(publicUrl($resume, 'ro')).'" />', false)
        ->assertSee('<link rel="alternate" hreflang="en" href="'.url(publicUrl($resume, 'en')).'" />', false)
        ->assertSee('<link rel="alternate" hreflang="x-default" href="'.url(publicUrl($resume, 'ro')).'" />', false)
        ->assertSee('<link rel="canonical" href="'.url(publicUrl($resume, 'en')).'" />', false)
        ->assertDontSee('hreflang="ru"', false);
});

test('pages with personal data are not cached by shared caches', function () {
    $response = $this->get(publicUrl(publicResume()))->assertOk();

    expect($response->headers->get('Cache-Control'))->toContain('private')->toContain('no-store');
});

// ---- Formularul „Contactează” ----

test('the contact form is shown when the email is hidden', function () {
    $this->get(publicUrl(publicResume()))
        ->assertSee('data-test="contact-form"', false);

    $this->get(publicUrl(publicResume('public', ['show_email' => true])))
        ->assertDontSee('data-test="contact-form"', false);
});

test('a visitor message reaches the owner without exposing the email', function () {
    Notification::fake();
    $resume = publicResume();

    $this->from(publicUrl($resume))
        ->post(publicUrl($resume, 'ro', '/contact'), [
            'name' => 'HR Demo',
            'email' => 'hr@company.test',
            'message' => 'Bună ziua, vă invităm la un interviu.',
        ])
        ->assertRedirect(url(publicUrl($resume)).'#contact')
        ->assertSessionHas('contact-sent');

    Notification::assertSentTo($resume->user, ResumeContactMessage::class, function (ResumeContactMessage $notification, array $channels, User $notifiable) use ($resume) {
        $mail = $notification->toMail($notifiable);
        $html = (string) view($mail->view['html'], $mail->viewData)->render();

        return $notification->resume->is($resume)
            && $notification->locale === 'ro'
            && $mail->replyTo === [['hr@company.test', 'HR Demo']]
            && str_contains($html, 'vă invităm la un interviu');
    });

    $this->get(publicUrl($resume))
        ->assertSee('data-test="contact-sent"', false)
        ->assertDontSee('secret-mail@example.com')
        ->assertDontSee($resume->user->email);
});

test('the contact message is escaped in the email', function () {
    $resume = publicResume();
    $notification = new ResumeContactMessage($resume, '<b>Bad</b>', 'x@example.com', '<script>alert(1)</script> [click](https://evil.test)');
    $mail = $notification->toMail($resume->user);
    $html = (string) view($mail->view['html'], $mail->viewData)->render();

    expect($html)->not->toContain('<script>')->not->toContain('<b>Bad</b>')
        ->toContain('&lt;script&gt;')
        ->not->toContain('href="https://evil.test"');
});

test('the contact form validates the input', function () {
    Notification::fake();
    $resume = publicResume();

    $this->from(publicUrl($resume))
        ->post(publicUrl($resume, 'ro', '/contact'), ['name' => '', 'email' => 'not-an-email', 'message' => 'scurt'])
        ->assertSessionHasErrors(['name', 'email', 'message'], errorBag: 'contact');

    Notification::assertNothingSent();
});

test('robots filling the hidden field get no email sent', function () {
    Notification::fake();
    $resume = publicResume();

    $this->post(publicUrl($resume, 'ro', '/contact'), [
        'name' => 'Bot', 'email' => 'bot@example.com', 'message' => 'Buy cheap stuff now please', 'website' => 'http://spam.test',
    ])->assertRedirect()->assertSessionHas('contact-sent');

    Notification::assertNothingSent();
});

test('the contact form is not available for private CVs or when the email is visible', function () {
    Notification::fake();
    $data = ['name' => 'HR', 'email' => 'hr@company.test', 'message' => 'Mesaj suficient de lung.'];

    $private = publicResume('private');
    $this->post(publicUrl($private, 'ro', '/contact'), $data)->assertNotFound();
    $this->actingAs($private->user)->post(publicUrl($private, 'ro', '/contact'), $data)->assertNotFound();

    $visible = publicResume('public', ['show_email' => true]);
    $this->post(publicUrl($visible, 'ro', '/contact'), $data)->assertNotFound();

    Notification::assertNothingSent();
});

test('the contact form is rate limited', function () {
    Notification::fake();
    config(['resumes.contact.per_hour' => 2]);
    $resume = publicResume();
    $data = ['name' => 'HR', 'email' => 'hr@company.test', 'message' => 'Mesaj suficient de lung.'];

    $this->post(publicUrl($resume, 'ro', '/contact'), $data)->assertRedirect();
    $this->post(publicUrl($resume, 'ro', '/contact'), $data)->assertRedirect();
    $this->post(publicUrl($resume, 'ro', '/contact'), $data)->assertTooManyRequests();

    Notification::assertSentToTimes($resume->user, ResumeContactMessage::class, 2);
});

test('the contact email is written in the owner language', function () {
    Notification::fake();
    $resume = publicResume();
    $resume->user->forceFill(['locale' => 'ru'])->save();

    $this->post(publicUrl($resume, 'en', '/contact'), ['name' => 'HR', 'email' => 'hr@company.test', 'message' => 'Hello, are you available?']);

    Notification::assertSentTo($resume->user, ResumeContactMessage::class, fn (ResumeContactMessage $n) => $n->locale === 'ru');
});

// ---- Anti-robot pe formularul „Contactează” ----

test('the contact form shows the captcha only when it is configured', function () {
    $resume = publicResume();

    $this->get(publicUrl($resume))->assertDontSee('data-test="captcha"', false);

    config(['captcha.providers.turnstile.site_key' => 'ts-site', 'captcha.providers.turnstile.secret' => 'ts-secret']);

    $this->get(publicUrl($resume))->assertSee('data-test="captcha"', false);
});

test('a contact message without a valid captcha token is not sent', function () {
    Notification::fake();
    config(['captcha.providers.turnstile.site_key' => 'ts-site', 'captcha.providers.turnstile.secret' => 'ts-secret']);
    \Illuminate\Support\Facades\Http::fake(['challenges.cloudflare.com/*' => \Illuminate\Support\Facades\Http::response(['success' => false])]);
    $resume = publicResume();

    $this->from(publicUrl($resume))
        ->post(publicUrl($resume, 'ro', '/contact'), [
            'name' => 'HR Demo',
            'email' => 'hr@company.test',
            'message' => 'Bună ziua, vă invităm la un interviu.',
            'cf-turnstile-response' => 'bad-token',
        ])
        ->assertSessionHasErrors(['captcha'], errorBag: 'contact');

    Notification::assertNothingSent();
});

test('a contact message with a valid captcha token is sent', function () {
    Notification::fake();
    config(['captcha.providers.turnstile.site_key' => 'ts-site', 'captcha.providers.turnstile.secret' => 'ts-secret']);
    \Illuminate\Support\Facades\Http::fake(['challenges.cloudflare.com/*' => \Illuminate\Support\Facades\Http::response(['success' => true])]);
    $resume = publicResume();

    $this->from(publicUrl($resume))
        ->post(publicUrl($resume, 'ro', '/contact'), [
            'name' => 'HR Demo',
            'email' => 'hr@company.test',
            'message' => 'Bună ziua, vă invităm la un interviu.',
            'cf-turnstile-response' => 'good-token',
        ])
        ->assertSessionHas('contact-sent');

    Notification::assertSentTo($resume->user, ResumeContactMessage::class);
});
