<?php

use App\Enums\ApplicationStatus;
use App\Jobs\SendResumeEmail;
use App\Mail\ResumeSendMail;
use App\Models\ApplicationEvent;
use App\Models\Company;
use App\Models\JobApplication;
use App\Models\JobPost;
use App\Models\Resume;
use App\Models\ResumeSend;
use App\Models\User;
use App\Sending\ResumeEmailSender;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

const TIMELINE_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0 Safari/537.36';

beforeEach(function () {
    $this->owner = User::factory()->company()->create();
    $this->company = Company::factory()->withOwner($this->owner)->verified()->create(['name' => 'Acme Labs']);
    $this->job = JobPost::factory()->for($this->company)->create(['title' => ['ro' => 'Inginer QA', 'en' => 'QA Engineer']]);

    $this->candidate = User::factory()->create();
    $this->resume = Resume::factory()->published('public')->initialized()->create(['user_id' => $this->candidate->id, 'title' => 'CV Ana']);
});

/** Candidatura pe platformă, făcută prin formularul real. */
function applyToJob(JobPost $job, Resume $resume, User $candidate): JobApplication
{
    test()->actingAs($candidate)
        ->post(route('jobs.apply', $job->id), ['resume_id' => $resume->id])
        ->assertRedirect();

    // Deschiderile următoare sunt ale vizitatorului, nu ale candidatului.
    auth()->logout();

    return JobApplication::query()->where('user_id', $candidate->id)->firstOrFail();
}

/** Deschiderea CV-ului de către un vizitator (companie), din linkul candidaturii. */
function openFromApplication(Resume $resume, JobApplication $application, string $ip = '10.1.1.1'): void
{
    auth()->logout();

    test()->withServerVariables(['REMOTE_ADDR' => $ip])
        ->withHeaders(['User-Agent' => TIMELINE_UA])
        ->get('/ro/cv/'.$resume->slug.'?utm_source=platform&utm_medium=job&utm_company=acme-labs&utm_content='.$application->tracking_token)
        ->assertOk();
}

/** Trimitere de CV pe email, până la plecarea efectivă (fără coadă reală). */
function sentEmail(Resume $resume, string $email = 'hr@firma.md'): ResumeSend
{
    Queue::fake();
    $send = app(ResumeEmailSender::class)->queue(
        user: $resume->user,
        resume: $resume,
        emails: [$email],
        subject: 'Candidatură',
        message: 'Bună ziua!',
        locale: $resume->default_locale,
        attachPdf: false,
    )->first();

    Mail::fake();
    (new SendResumeEmail($send->id))->handle();

    return $send->fresh();
}

test('applying on the platform starts the timeline and gives the application a tracking token', function () {
    $application = applyToJob($this->job, $this->resume, $this->candidate);

    expect($application->tracking_token)->toHaveLength(64)
        ->and($application->status)->toBe(ApplicationStatus::Pending);

    $events = $application->events;
    expect($events)->toHaveCount(1)
        ->and($events->first()->type)->toBe(ApplicationEvent::TYPE_APPLIED)
        ->and($events->first()->user_id)->toBe($this->candidate->id);
});

test('opening the CV from the application link is recorded once, with the company name', function () {
    $application = applyToJob($this->job, $this->resume, $this->candidate);

    openFromApplication($this->resume, $application);
    openFromApplication($this->resume, $application); // a doua deschidere în 30 de minute nu se mai numără

    $opened = $application->events()->where('type', ApplicationEvent::TYPE_OPENED)->get();
    expect($opened)->toHaveCount(1)
        ->and($opened->first()->actor)->toBe('Acme Labs');
});

test('bots and the candidate themselves do not add opened events', function () {
    $application = applyToJob($this->job, $this->resume, $this->candidate);

    $this->withHeaders(['User-Agent' => 'Googlebot/2.1'])
        ->get('/ro/cv/'.$this->resume->slug.'?utm_content='.$application->tracking_token)
        ->assertOk();

    $this->actingAs($this->candidate)
        ->get('/ro/cv/'.$this->resume->slug.'?utm_content='.$application->tracking_token)
        ->assertOk();

    expect($application->events()->where('type', ApplicationEvent::TYPE_OPENED)->count())->toBe(0);
});

test('the company moves the application to accepted and the candidate sees the timeline', function () {
    $application = applyToJob($this->job, $this->resume, $this->candidate);
    openFromApplication($this->resume, $application);

    Livewire::actingAs($this->owner)
        ->test('pages::company.jobs.applications', ['job' => $this->job])
        ->call('setStatus', $application->id, 'accepted')
        ->assertHasNoErrors();

    $application->refresh();
    expect($application->status)->toBe(ApplicationStatus::Accepted)
        ->and($application->status_changed_at)->not->toBeNull();

    $response = $application->events()->where('type', ApplicationEvent::TYPE_RESPONSE)->first();
    expect($response->status)->toBe(ApplicationStatus::Accepted)
        ->and($response->actor)->toBe('Acme Labs');

    $this->actingAs($this->candidate)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-type="opened"', false)
        ->assertSee('data-type="response"', false);
});

test('the company cannot change a status with a value outside the choices', function () {
    $application = applyToJob($this->job, $this->resume, $this->candidate);

    Livewire::actingAs($this->owner)
        ->test('pages::company.jobs.applications', ['job' => $this->job])
        ->call('setStatus', $application->id, 'no_response');

    expect($application->fresh()->status)->toBe(ApplicationStatus::Pending);
});

test('another company cannot open the applications of this posting', function () {
    $other = User::factory()->company()->create();
    Company::factory()->withOwner($other)->verified()->create(['name' => 'Other']);

    $this->actingAs($other)
        ->get(route('company.jobs.applications', $this->job))
        ->assertForbidden();
});

test('the company applications page links to the CV received with the application', function () {
    $application = applyToJob($this->job, $this->resume, $this->candidate);

    Livewire::actingAs($this->owner)
        ->test('pages::company.jobs.applications', ['job' => $this->job])
        ->assertSee(route('company.applications.cv', $application), false)
        ->assertSee(route('company.applications.pdf', $application), false);
});

test('a CV sent by email is marked as sent and the email carries signed answer buttons', function () {
    $send = sentEmail($this->resume);

    expect($send->status)->toBe(ResumeSend::STATUS_SENT)
        ->and($send->events()->where('type', ApplicationEvent::TYPE_SENT)->count())->toBe(1);

    $html = (new ResumeSendMail($send))->render();
    expect($html)->toContain('Acceptă')
        ->and($html)->toContain('Lasă în așteptare')
        ->and($html)->toContain('Respinge')
        ->and($html)->toContain('/respond/'.$send->tracking_token.'/accepted')
        ->and($html)->toContain('signature=');
});

test('the company answers from the email with a confirmation step and the answer is saved in the timeline', function () {
    $send = sentEmail($this->resume);
    $url = URL::signedRoute('resumes.send.respond', ['token' => $send->tracking_token, 'decision' => 'rejected']);

    // GET nu schimbă nimic (scanerele de email pot deschide linkurile).
    $this->get($url)->assertOk()->assertSee('Confirm that the answer for hr@firma.md is: Rejected.', false);
    expect($send->fresh()->response)->toBeNull();

    $this->post($url)->assertOk()->assertSee('Thank you. The answer is saved: Rejected.', false);

    $send->refresh();
    expect($send->response)->toBe(ApplicationStatus::Rejected)
        ->and($send->responded_at)->not->toBeNull();

    $response = $send->events()->where('type', ApplicationEvent::TYPE_RESPONSE)->first();
    expect($response->status)->toBe(ApplicationStatus::Rejected)
        ->and($response->actor)->toBe('firma.md');
});

test('an unsigned or invalid answer link is refused', function () {
    $send = sentEmail($this->resume);

    $this->get(route('resumes.send.respond', ['token' => $send->tracking_token, 'decision' => 'accepted']))
        ->assertForbidden();

    $this->get(URL::signedRoute('resumes.send.respond', ['token' => $send->tracking_token, 'decision' => 'no_response']))
        ->assertNotFound();

    expect($send->fresh()->response)->toBeNull();
});

test('an email with no answer after three months becomes no reply, and the date is when it expired', function () {
    $waiting = sentEmail($this->resume, 'a@firma.md');
    $pending = sentEmail($this->resume, 'b@firma.md');
    $accepted = sentEmail($this->resume, 'c@firma.md');
    $recent = sentEmail($this->resume, 'd@firma.md');

    $waiting->update(['sent_at' => now()->subMonths(4)]);
    $pending->update(['sent_at' => now()->subMonths(4), 'response' => ApplicationStatus::Pending]);
    $accepted->update(['sent_at' => now()->subMonths(4), 'response' => ApplicationStatus::Accepted]);
    $recent->update(['sent_at' => now()->subMonth()]);

    $this->artisan('applications:expire-no-response')->assertSuccessful();

    expect($waiting->fresh()->response)->toBe(ApplicationStatus::NoResponse)
        ->and($pending->fresh()->response)->toBe(ApplicationStatus::NoResponse)
        ->and($accepted->fresh()->response)->toBe(ApplicationStatus::Accepted)
        ->and($recent->fresh()->response)->toBeNull();

    $expired = $waiting->fresh()->events()->where('type', ApplicationEvent::TYPE_NO_RESPONSE)->first();
    expect($expired->occurred_at->toDateString())->toBe($waiting->sent_at->copy()->addMonths(3)->toDateString());
});
