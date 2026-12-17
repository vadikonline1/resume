<?php

use App\Enums\ApplicationStatus;
use App\Jobs\EvaluateJobApplication;
use App\Models\AiSetting;
use App\Models\Company;
use App\Models\JobApplication;
use App\Models\JobPost;
use App\Models\Resume;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    Http::preventStrayRequests();
    config(['ai.platform.key' => 'platform-test-key', 'ai.platform.monthly_limit' => 50]);

    $this->owner = User::factory()->company()->create(['locale' => 'ro']);
    $this->company = Company::factory()->withOwner($this->owner)->verified()->create(['name' => 'Acme Labs']);
    $this->job = JobPost::factory()->for($this->company)->create(['title' => ['ro' => 'Inginer QA', 'en' => 'QA Engineer']]);

    $this->applications = collect(range(1, 2))->map(function () {
        $candidate = User::factory()->create();
        $resume = Resume::factory()->published('public')->initialized()->create(['user_id' => $candidate->id, 'title' => 'CV']);

        return JobApplication::query()->create([
            'job_post_id' => $this->job->id,
            'user_id' => $candidate->id,
            'resume_id' => $resume->id,
            'status' => ApplicationStatus::Pending,
        ]);
    });

    AiSetting::query()->create(['user_id' => $this->owner->id, 'consent_at' => now()]);
});

test('criteria are saved on the job', function () {
    Livewire::actingAs($this->owner)
        ->test('pages::company.jobs.applications', ['job' => $this->job])
        ->set('criteria.min_years', '3')
        ->set('criteria.languages', 'Română, Engleză')
        ->set('criteria.city', 'Chișinău')
        ->call('saveCriteria')
        ->assertHasNoErrors();

    expect($this->job->fresh()->ai_criteria)->toMatchArray([
        'min_years' => 3,
        'languages' => ['Română', 'Engleză'],
        'city' => 'Chișinău',
    ]);
});

test('evaluate queues only the candidates without an evaluation', function () {
    Queue::fake();

    $first = $this->applications->first();
    $first->evaluation()->create([
        'verdict' => 'fit', 'score' => 70, 'reason' => 'Deja evaluat.', 'checks' => [],
        'source' => 'own', 'model' => 'x', 'evaluated_at' => now(),
    ]);

    Livewire::actingAs($this->owner)
        ->test('pages::company.jobs.applications', ['job' => $this->job])
        ->call('evaluate');

    Queue::assertPushed(EvaluateJobApplication::class, 1);
    Queue::assertPushed(EvaluateJobApplication::class, fn ($job) => $job->jobApplicationId === $this->applications->last()->id && $job->actorId === $this->owner->id);
});

test('the platform limit caps how many candidates are queued', function () {
    Queue::fake();
    config(['ai.platform.monthly_limit' => 1]);

    Livewire::actingAs($this->owner)
        ->test('pages::company.jobs.applications', ['job' => $this->job])
        ->call('evaluate', true);

    Queue::assertPushed(EvaluateJobApplication::class, 1);
});

test('without consent nothing is queued', function () {
    Queue::fake();
    AiSetting::query()->where('user_id', $this->owner->id)->update(['consent_at' => null]);

    Livewire::actingAs($this->owner)
        ->test('pages::company.jobs.applications', ['job' => $this->job])
        ->call('evaluate');

    Queue::assertNothingPushed();
});

test('evaluations and their reasons show on the applications page', function () {
    $application = $this->applications->first();
    $application->evaluation()->create([
        'verdict' => 'review', 'score' => 55, 'reason' => 'Lipsește informația despre limbi.', 'checks' => [
            ['criterion' => 'Limbi: română', 'status' => 'unknown', 'note' => 'Nu este menționată.'],
        ],
        'source' => 'platform', 'model' => 'claude-haiku-5-5', 'criteria_hash' => null, 'evaluated_at' => now(),
    ]);

    Livewire::actingAs($this->owner)
        ->test('pages::company.jobs.applications', ['job' => $this->job])
        ->assertSee('De verificat')
        ->assertSee('Lipsește informația despre limbi.')
        ->assertSee('Potrivire 55%');
});

test('a company outsider cannot open the evaluation page', function () {
    $outsider = User::factory()->company()->create();
    Company::factory()->withOwner($outsider)->verified()->create();

    $this->actingAs($outsider)
        ->get(route('company.jobs.applications', $this->job))
        ->assertForbidden();
});
