<?php

use App\Enums\ApplicationStatus;
use App\Models\ApplicationEvent;
use App\Models\Company;
use App\Models\JobApplication;
use App\Models\JobPost;
use App\Models\Resume;
use App\Models\ResumeView;
use App\Models\User;
use App\Notifications\JobApplicationReceived;
use App\Notifications\JobApplicationStatusChanged;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

const COMPANY_UA = ['User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0 Safari/537.36'];

beforeEach(function () {
    Notification::fake();

    $this->owner = User::factory()->company()->create();
    $this->company = Company::factory()->withOwner($this->owner)->create(['name' => 'Acme Labs']);
    $this->job = JobPost::factory()->for($this->company)->create(['title' => ['ro' => 'Inginer QA', 'en' => 'QA Engineer']]);

    $this->candidate = User::factory()->create(['name' => 'Ana Popescu']);
    $this->resume = Resume::factory()->initialized()->create(['user_id' => $this->candidate->id, 'title' => 'CV Ana']);
    $this->resume->personal->update(['phone' => '+373 600 111', 'address' => 'Strada Ascunsa 7', 'birth_date' => '1990-01-02']);
});

function applyWithPrivateCv(): JobApplication
{
    test()->actingAs(test()->candidate)
        ->post(route('jobs.apply', test()->job->id), ['resume_id' => test()->resume->id, 'message' => 'Bună ziua!'])
        ->assertSessionHas('status', 'job-applied');

    return JobApplication::query()->firstOrFail();
}

test('the company opens the CV it received even when the CV is private on the web', function () {
    expect($this->resume->mode())->toBe('private');
    $application = applyWithPrivateCv();

    $this->actingAs($this->owner)->withHeaders(COMPANY_UA)
        ->get(route('company.applications.cv', $application))
        ->assertOk()
        ->assertSee('Ana Popescu')
        ->assertSee('+373 600 111')
        ->assertSee($this->candidate->email)
        ->assertDontSee('Strada Ascunsa 7')
        ->assertDontSee('1990-01-02');

    // Pe web CV-ul rămâne privat.
    $this->get(route('resumes.public', ['locale' => 'ro', 'slug' => $this->resume->slug]))->assertNotFound();

    expect($application->events()->where('type', ApplicationEvent::TYPE_OPENED)->value('actor'))->toBe('Acme Labs')
        ->and(ResumeView::query()->where('resume_id', $this->resume->id)->value('utm_source'))->toBe('platform');
});

test('the company downloads the CV as a PDF', function () {
    $application = applyWithPrivateCv();

    $this->actingAs($this->owner)
        ->get(route('company.applications.pdf', $application))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

test('nobody outside the company opens the CV of an application', function () {
    $application = applyWithPrivateCv();
    $other = User::factory()->company()->create();
    Company::factory()->withOwner($other)->verified()->create();

    foreach (['company.applications.cv', 'company.applications.pdf', 'company.applications.photo'] as $route) {
        $this->actingAs($other)->get(route($route, $application))->assertForbidden();
        $this->actingAs(User::factory()->create())->get(route($route, $application))->assertForbidden();
    }

    auth()->logout();
    $this->get(route('company.applications.cv', $application))->assertRedirect(route('login'));
});

test('withdrawing hides the application and closes the access to the CV', function () {
    $application = applyWithPrivateCv();

    Livewire::actingAs($this->candidate)
        ->test('pages::applications.index')
        ->assertSee('data-test="my-application-withdraw"', false)
        ->call('withdraw', $application->id)
        ->assertDontSee('data-test="my-application-withdraw"', false);

    expect($application->fresh()->status)->toBe(ApplicationStatus::Withdrawn);

    $this->actingAs($this->owner)->get(route('company.applications.cv', $application))->assertForbidden();
    Livewire::actingAs($this->owner)
        ->test('pages::company.jobs.applications', ['job' => $this->job])
        ->assertDontSee('Ana Popescu')
        ->assertSee('data-test="applications-empty"', false);
});

test('a withdrawn candidate can apply again and the history is kept', function () {
    $application = applyWithPrivateCv();
    Livewire::actingAs($this->candidate)->test('pages::applications.index')->call('withdraw', $application->id);

    $this->actingAs($this->candidate)->get(route('jobs.show', ['locale' => 'ro', 'job' => $this->job->id]))->assertSee('job-apply-form', false);
    $this->post(route('jobs.apply', $this->job->id), ['resume_id' => $this->resume->id])->assertSessionHas('status', 'job-applied');

    expect(JobApplication::count())->toBe(1)
        ->and($application->fresh()->status)->toBe(ApplicationStatus::Pending)
        ->and($application->events()->pluck('type')->all())->toBe(['applied', 'withdrawn', 'applied']);
});

test('a candidate cannot withdraw the application of somebody else', function () {
    $application = applyWithPrivateCv();

    Livewire::actingAs(User::factory()->create())->test('pages::applications.index')->call('withdraw', $application->id)->assertNotFound();
    expect($application->fresh()->isWithdrawn())->toBeFalse();
});

test('the company is told about a new application and the candidate about a new status, once', function () {
    $colleague = User::factory()->company()->create();
    $this->company->members()->attach($colleague, ['role' => 'member']);

    $application = applyWithPrivateCv();

    Notification::assertSentTo($this->owner, JobApplicationReceived::class, function ($notification) {
        $mail = $notification->toMail($this->owner);

        return str_contains((string) $mail->render(), 'Bună ziua!') && $mail->replyTo === [];
    });
    Notification::assertNotSentTo($colleague, JobApplicationReceived::class);

    Livewire::actingAs($this->owner)
        ->test('pages::company.jobs.applications', ['job' => $this->job])
        ->call('setStatus', $application->id, 'interview')
        ->call('setStatus', $application->id, 'interview');

    Notification::assertSentToTimes($this->candidate, JobApplicationStatusChanged::class, 1);
    expect($application->events()->where('type', ApplicationEvent::TYPE_RESPONSE)->count())->toBe(1);
});

test('the status list shows the saved status when the page is opened again', function () {
    $application = applyWithPrivateCv();
    $application->forceFill(['status' => ApplicationStatus::Accepted])->save();

    $html = $this->actingAs($this->owner)->get(route('company.jobs.applications', $this->job))->assertOk()->getContent();

    // „selected” poate sta înainte sau după „value”.
    preg_match_all('/<option(?=[^>]*\sselected)[^>]*\svalue="([a-z]+)"/', (string) $html, $selected);
    expect($selected[1])->toBe(['accepted']);
});

test('applications of a deactivated account disappear from the company page instead of breaking it', function () {
    applyWithPrivateCv();
    $this->candidate->delete();

    $this->actingAs($this->owner)
        ->get(route('company.jobs.applications', $this->job))
        ->assertOk()
        ->assertSee('data-test="applications-empty"', false);
});

test('new applications are counted until the company opens the list', function () {
    applyWithPrivateCv();

    $this->actingAs($this->owner)->get(route('company.jobs'))->assertSee('data-test="job-new-applications"', false);
    $this->get(route('company.jobs.applications', $this->job))->assertOk()->assertSee('data-test="application-new"', false);
    $this->get(route('company.jobs'))->assertDontSee('data-test="job-new-applications"', false);
});

test('the company dashboard counts postings, applications and unread messages', function () {
    applyWithPrivateCv();

    $this->actingAs($this->owner)->get(route('dashboard'))
        ->assertOk()
        ->assertSeeInOrder(['data-test="company-stat-jobs">1<', 'data-test="company-stat-applications">1<', 'data-test="company-stat-new">1<', 'data-test="company-stat-messages">0<'], false)
        ->assertSee('Ana Popescu');
});

test('a closed or deleted posting stays in the history, without a dead link', function (string $how) {
    applyWithPrivateCv();
    $how === 'closed' ? $this->job->close() : $this->job->delete();

    foreach ([route('dashboard'), route('applications.index')] as $url) {
        $this->actingAs($this->candidate)->get($url)
            ->assertOk()
            ->assertSee('Acme Labs')
            ->assertDontSee('/jobs/'.$this->job->id.'"', false);
    }
})->with(['closed', 'deleted']);

test('the CV of an application is closed with a deleted posting', function () {
    $application = applyWithPrivateCv();
    $this->job->delete();

    $this->actingAs($this->owner)->get(route('company.applications.cv', $application))->assertNotFound();
});

test('a guest comes back to the posting after logging in', function () {
    $url = route('jobs.show', ['locale' => 'ro', 'job' => $this->job->id]);
    $this->get($url)->assertOk();

    $this->post(route('login.store'), ['email' => $this->candidate->email, 'password' => 'password'])->assertRedirect($url);
});
