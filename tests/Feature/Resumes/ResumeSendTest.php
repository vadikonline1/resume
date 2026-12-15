<?php

use App\Jobs\SendResumeEmail;
use App\Mail\ResumeSendMail;
use App\Models\EmailSuppression;
use App\Models\Resume;
use App\Models\ResumeSend;
use App\Models\ResumeView;
use App\Models\User;
use App\Sending\ResumeEmailSender;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

const SEND_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0 Safari/537.36';

/** CV public, cu nume (pentru emailul și PDF-ul de trimitere). */
function publicCvForSending(string $mode = 'public'): Resume
{
    return Resume::factory()->initialized()->published($mode)->create();
}

/** Trimitere directă (fără formular), ca în testele de tracking. */
function queueSend(Resume $resume, string $email = 'hr@firma.md', array $overrides = []): ResumeSend
{
    // Fără job rulat: rândul rămâne „în coadă” până îl rulează testul explicit.
    Queue::fake();

    return app(ResumeEmailSender::class)->queue(
        user: $resume->user,
        resume: $resume,
        emails: [$email],
        subject: 'Candidatură',
        message: 'Bună ziua!',
        locale: $resume->default_locale,
        attachPdf: $overrides['attachPdf'] ?? false,
    )->first();
}

function sendForm(Resume $resume)
{
    return Livewire::actingAs($resume->user)->test('pages::resumes.send', ['resume' => $resume]);
}

// ---- Formularul de trimitere ----

test('the owner sends the CV to several addresses, one tracked send per address', function () {
    Mail::fake();
    $resume = publicCvForSending();

    sendForm($resume)
        ->set('emails', "HR@Firma.md, jobs@other.example.com\nhr@firma.md")
        ->set('subject', 'Candidatură developer')
        ->set('message', 'Vă trimit CV-ul meu.')
        ->set('attachPdf', true)
        ->call('send')
        ->assertHasNoErrors();

    expect(ResumeSend::count())->toBe(2);

    $hr = ResumeSend::query()->where('recipient_email', 'hr@firma.md')->sole();
    expect($hr->recipient_domain)->toBe('firma.md')
        ->and($hr->status)->toBe(ResumeSend::STATUS_SENT)
        ->and($hr->sent_at)->not->toBeNull()
        ->and($hr->attach_pdf)->toBeTrue()
        ->and($hr->tracking_token)->toHaveLength(64);

    Mail::assertSent(ResumeSendMail::class, 2);
    Mail::assertSent(ResumeSendMail::class, fn (ResumeSendMail $mail) => $mail->hasTo('hr@firma.md') && $mail->send->is($hr));
});

test('each address gets its own queued job', function () {
    Queue::fake();
    $resume = publicCvForSending();

    sendForm($resume)
        ->set('emails', 'a@firma.md, b@firma.md')
        ->set('subject', 'CV')
        ->call('send')
        ->assertHasNoErrors();

    Queue::assertPushed(SendResumeEmail::class, 2);
    expect(ResumeSend::query()->where('status', ResumeSend::STATUS_QUEUED)->count())->toBe(2);
});

test('the email links to the CV through the tracking URL and replies to the owner', function () {
    $resume = publicCvForSending();
    $send = queueSend($resume, 'hr@firma.md', ['attachPdf' => true]);

    $mail = new ResumeSendMail($send);
    $html = $mail->render();

    expect($html)->toContain(route('resumes.send.track', ['token' => $send->tracking_token]))
        ->and($html)->toContain('Bună ziua!')
        ->and($html)->toContain(URL::signedRoute('resumes.send.unsubscribe', ['token' => $send->tracking_token]))
        ->and($mail->hasReplyTo($resume->user->email))->toBeTrue()
        ->and($mail->hasSubject('Candidatură'))->toBeTrue()
        ->and($mail->attachments())->toHaveCount(1);
});

test('the PDF attachment is optional and leaves out the hidden contact data', function () {
    $resume = publicCvForSending();
    $resume->personal->update(['email' => 'ascuns@example.com', 'phone' => '+373 60 000 111']);

    $without = queueSend($resume, 'a@firma.md', ['attachPdf' => false]);
    expect((new ResumeSendMail($without))->attachments())->toBeEmpty();

    $with = queueSend($resume, 'b@firma.md', ['attachPdf' => true]);
    $html = (new ResumeSendMail($with))->render();
    expect($html)->not->toContain('ascuns@example.com')->and($html)->not->toContain('+373 60 000 111');
});

test('invalid addresses, too many addresses and private CVs are refused', function () {
    Mail::fake();
    $resume = publicCvForSending();

    sendForm($resume)->set('emails', 'nu-e-email, altcineva@firma.md')->set('subject', 'CV')->call('send')
        ->assertHasErrors(['emails']);

    $many = collect(range(1, (int) config('resumes.send.max_recipients') + 1))->map(fn ($i) => "firma{$i}@example.com")->implode(', ');
    sendForm($resume)->set('emails', $many)->set('subject', 'CV')->call('send')->assertHasErrors(['emails']);

    $private = publicCvForSending('private');
    sendForm($private)->set('emails', 'hr@firma.md')->set('subject', 'CV')->call('send')->assertHasErrors(['resume']);

    expect(ResumeSend::count())->toBe(0);
    Mail::assertNothingSent();
});

test('a language the CV does not have is refused', function () {
    Mail::fake();
    $resume = publicCvForSending();

    sendForm($resume)->set('emails', 'hr@firma.md')->set('subject', 'CV')->set('locale', 'en')->call('send')
        ->assertHasErrors(['locale']);

    expect(ResumeSend::count())->toBe(0);
});

test('an address contacted in the last 24 hours is not contacted again', function () {
    Mail::fake();
    $resume = publicCvForSending();
    queueSend($resume, 'hr@firma.md');

    sendForm($resume)->set('emails', 'HR@firma.md')->set('subject', 'CV')->call('send')
        ->assertHasErrors(['emails']);

    expect(ResumeSend::count())->toBe(1);
});

test('the duplicate block ends after the 24 hour window', function () {
    Mail::fake();
    $resume = publicCvForSending();
    $old = queueSend($resume, 'hr@firma.md');
    $old->update(['created_at' => now()->subHours(25)]);

    sendForm($resume)->set('emails', 'hr@firma.md')->set('subject', 'CV')->call('send')
        ->assertHasNoErrors();

    expect(ResumeSend::query()->where('recipient_email', 'hr@firma.md')->count())->toBe(2);
});

test('an address that unsubscribed is refused', function () {
    Mail::fake();
    $resume = publicCvForSending();
    EmailSuppression::query()->create(['email' => 'nu@firma.md', 'reason' => 'unsubscribed']);

    sendForm($resume)->set('emails', 'nu@firma.md')->set('subject', 'CV')->call('send')
        ->assertHasErrors(['emails']);

    expect(ResumeSend::count())->toBe(0);
});

test('the daily limit counts addresses over the last 24 hours', function () {
    Mail::fake();
    config(['resumes.send.daily_limit' => 2]);
    $resume = publicCvForSending();

    sendForm($resume)->set('emails', 'a@firma.md, b@firma.md')->set('subject', 'CV')->call('send')
        ->assertHasNoErrors();

    sendForm($resume)->set('emails', 'c@firma.md')->set('subject', 'CV')->call('send')
        ->assertHasErrors(['emails']);

    expect(ResumeSend::count())->toBe(2);
});

test('only the owner can open the send page', function () {
    $resume = publicCvForSending();
    $stranger = User::factory()->create();

    $this->actingAs($stranger)->get(route('resumes.send', $resume))->assertForbidden();
    $this->actingAs($resume->user)->get(route('resumes.send', $resume))
        ->assertOk()
        ->assertSee('data-test="send-form"', false);
});

test('the send history shows the recipient and its status', function () {
    Mail::fake();
    $resume = publicCvForSending();
    queueSend($resume, 'hr@firma.md');

    $this->actingAs($resume->user)->get(route('resumes.send', $resume))
        ->assertOk()
        ->assertSee('hr@firma.md')
        ->assertSee('data-test="send-row"', false);
});

// ---- Linkul de urmărire ----

test('the tracking link redirects to the CV with utm parameters and counts the visit for that send', function () {
    $resume = publicCvForSending();
    $send = queueSend($resume, 'hr@firma.md');

    $response = $this->get(route('resumes.send.track', ['token' => $send->tracking_token]));

    $response->assertRedirect();
    $location = parse_url($response->headers->get('Location'));
    parse_str($location['query'] ?? '', $query);

    expect($location['path'])->toBe("/ro/cv/{$resume->slug}")
        ->and($query)->toMatchArray([
            'utm_source' => 'firma.md',
            'utm_medium' => 'email',
            'utm_campaign' => 'cv_send',
            'utm_content' => $send->tracking_token,
        ]);

    $this->withHeaders(['User-Agent' => SEND_UA])
        ->get($location['path'].'?'.$location['query'])
        ->assertOk();

    $view = ResumeView::query()->where('resume_id', $resume->id)->sole();
    expect($view->send_id)->toBe($send->id)
        ->and($view->utm_source)->toBe('firma.md')
        ->and($view->utm_medium)->toBe('email');
});

test('a visit without the send token is not linked to a send', function () {
    $resume = publicCvForSending();
    queueSend($resume, 'hr@firma.md');

    $this->withHeaders(['User-Agent' => SEND_UA])->get("/ro/cv/{$resume->slug}")->assertOk();

    expect(ResumeView::query()->where('resume_id', $resume->id)->sole()->send_id)->toBeNull();
});

test('the owner opening the tracking link is not counted', function () {
    $resume = publicCvForSending();
    $send = queueSend($resume, 'hr@firma.md');

    $this->actingAs($resume->user)
        ->withHeaders(['User-Agent' => SEND_UA])
        ->get(route('resumes.send.track', ['token' => $send->tracking_token]));
    $this->actingAs($resume->user)
        ->withHeaders(['User-Agent' => SEND_UA])
        ->get("/ro/cv/{$resume->slug}?utm_content={$send->tracking_token}")
        ->assertOk();

    expect(ResumeView::query()->count())->toBe(0);
});

test('an unknown tracking token is a 404', function () {
    $this->get('/t/'.str_repeat('a', 64))->assertNotFound();
});

test('the utm source follows the configured mode', function () {
    $resume = publicCvForSending();
    $send = queueSend($resume, 'hr@firma.md');

    config(['resumes.send.utm_source_mode' => 'domain']);
    expect($send->utmSource())->toBe('firma.md');

    config(['resumes.send.utm_source_mode' => 'token']);
    expect($send->utmSource())->toBe($send->tracking_token);

    config(['resumes.send.utm_source_mode' => 'email']);
    expect($send->utmSource())->toBe('hr@firma.md');
});

// ---- Dezabonare și joburi ----

test('a signed unsubscribe link is confirmed with a POST and stops future sends', function () {
    Mail::fake();
    $resume = publicCvForSending();
    $send = queueSend($resume, 'hr@firma.md');
    $signed = URL::signedRoute('resumes.send.unsubscribe', ['token' => $send->tracking_token]);

    $this->get(route('resumes.send.unsubscribe', ['token' => $send->tracking_token]))->assertForbidden();

    $this->get($signed)->assertOk()->assertSee('data-test="unsubscribe-confirm"', false);
    expect(EmailSuppression::covers('hr@firma.md'))->toBeFalse();

    $this->post($signed)->assertOk()->assertSee('data-test="unsubscribe-done"', false);
    expect(EmailSuppression::covers('hr@firma.md'))->toBeTrue()
        ->and($send->fresh()->status)->toBe(ResumeSend::STATUS_SUPPRESSED);

    (new SendResumeEmail($send->id))->handle();
    Mail::assertNothingSent();
});

test('a suppressed address is skipped by the job even if it was queued before', function () {
    Mail::fake();
    $resume = publicCvForSending();
    $send = queueSend($resume, 'hr@firma.md');
    EmailSuppression::query()->create(['email' => 'hr@firma.md', 'reason' => 'unsubscribed']);

    (new SendResumeEmail($send->id))->handle();

    expect($send->fresh()->status)->toBe(ResumeSend::STATUS_SUPPRESSED);
    Mail::assertNothingSent();
});

test('a CV made private after queueing is not sent', function () {
    Mail::fake();
    $resume = publicCvForSending();
    $send = queueSend($resume, 'hr@firma.md');
    $resume->update(['privacy' => array_merge($resume->privacySettings(), ['mode' => 'private'])]);

    (new SendResumeEmail($send->id))->handle();

    expect($send->fresh())->status->toBe(ResumeSend::STATUS_FAILED)
        ->and($send->fresh()->error)->toBe('cv_not_public');
    Mail::assertNothingSent();
});

// ---- Fiecare companie primește emailul doar către ea ----

test('each company gets its own email, addressed only to it, never in TO or CC together', function () {
    Mail::fake();
    $resume = publicCvForSending();
    $addresses = ['hr@firma.md', 'jobs@other.example.com', 'cariere@third.example.com'];

    Queue::fake();
    sendForm($resume)
        ->set('emails', implode(', ', $addresses))
        ->set('subject', 'Candidatură developer')
        ->call('send')
        ->assertHasNoErrors();

    Queue::assertPushed(SendResumeEmail::class, 3);

    foreach (ResumeSend::all() as $send) {
        (new SendResumeEmail($send->id))->handle();
    }

    Mail::assertSentCount(3);

    foreach ($addresses as $address) {
        Mail::assertSent(ResumeSendMail::class, function (ResumeSendMail $mail) use ($address) {
            return count($mail->to) === 1
                && $mail->hasTo($address)
                && $mail->cc === []
                && $mail->bcc === [];
        });
    }
});

// ---- Subiectul se completează cu Headline-ul CV-ului ----

test('the subject is prefilled with the CV headline and follows the CV language until edited', function () {
    $resume = publicCvForSending();
    $resume->update(['default_locale' => 'ro', 'enabled_locales' => ['ro', 'en']]);
    $resume->personal->setTranslation('headline', 'ro', 'Dezvoltator PHP')
        ->setTranslation('headline', 'en', 'PHP developer')
        ->save();

    sendForm($resume)
        ->assertSet('subject', 'Dezvoltator PHP')
        ->set('locale', 'en')
        ->assertSet('subject', 'PHP developer')
        ->set('subject', 'Aplicație personalizată')
        ->set('locale', 'ro')
        ->assertSet('subject', 'Aplicație personalizată');
});

test('the subject falls back to the default-language headline, then to the CV title', function () {
    $resume = publicCvForSending();
    $resume->update(['default_locale' => 'ro', 'enabled_locales' => ['ro', 'en']]);
    $resume->personal->setTranslation('headline', 'ro', 'Dezvoltator PHP')->save();

    sendForm($resume)->set('locale', 'en')->assertSet('subject', 'Dezvoltator PHP');

    $resume->personal->setTranslation('headline', 'ro', '')->save();
    sendForm($resume)->assertSet('subject', 'CV: '.$resume->title);
});
