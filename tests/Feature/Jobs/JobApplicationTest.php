<?php

use App\Models\Company;
use App\Models\JobApplication;
use App\Models\JobPost;
use App\Models\Resume;
use App\Models\User;

beforeEach(function () {
    $this->company = Company::factory()->verified()->create(['name' => 'Acme Labs']);
    $this->job = JobPost::factory()->for($this->company)->create(['title' => ['ro' => 'Inginer QA', 'en' => 'QA Engineer']]);
});

test('a guest sees a login prompt on the posting, not an apply form, and cannot apply', function () {
    $this->withHeader('Accept-Language', '')
        ->get(route('jobs.show', ['locale' => 'ro', 'job' => $this->job->id]))
        ->assertOk()
        ->assertSee('Autentifică-te cu un cont de candidat ca să aplici cu CV-ul tău.')
        ->assertDontSee('job-apply-form', false);

    $this->post(route('jobs.apply', $this->job->id), ['resume_id' => 1])->assertRedirect(route('login'));

    expect(JobApplication::count())->toBe(0);
});

test('a candidate applies with one of their CVs and the application shows only in their dashboard', function () {
    $candidate = User::factory()->create();
    $resume = Resume::factory()->initialized()->create(['user_id' => $candidate->id, 'title' => 'CV Ana']);
    $other = JobPost::factory()->for($this->company)->create(['title' => ['ro' => 'Anunț Nealiniat', 'en' => 'Other job']]);

    $this->actingAs($candidate)
        ->post(route('jobs.apply', $this->job->id), ['resume_id' => $resume->id, 'message' => 'Bună ziua!'])
        ->assertRedirect()
        ->assertSessionHas('status', 'job-applied');

    expect(JobApplication::query()->where('user_id', $candidate->id)->first())
        ->job_post_id->toBe($this->job->id)
        ->resume_id->toBe($resume->id)
        ->message->toBe('Bună ziua!');

    $this->actingAs($candidate)
        ->withHeader('Accept-Language', '')
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-test="dashboard-application"', false)
        ->assertSee('Inginer QA')
        ->assertDontSee('Anunț Nealiniat');
});

test('the dashboard says so when the candidate has not applied to anything', function () {
    $candidate = User::factory()->create();

    $this->actingAs($candidate)
        ->withHeader('Accept-Language', '')
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Nu ai aplicat încă la niciun anunț.');
});

test('a second application to the same posting is refused, the first one stays', function () {
    $candidate = User::factory()->create();
    $first = Resume::factory()->initialized()->create(['user_id' => $candidate->id]);
    $second = Resume::factory()->initialized()->create(['user_id' => $candidate->id]);

    $this->actingAs($candidate)->post(route('jobs.apply', $this->job->id), ['resume_id' => $first->id]);
    $this->actingAs($candidate)
        ->post(route('jobs.apply', $this->job->id), ['resume_id' => $second->id])
        ->assertSessionHas('status', 'job-already-applied');

    expect(JobApplication::query()->where('user_id', $candidate->id)->count())->toBe(1)
        ->and(JobApplication::query()->where('user_id', $candidate->id)->value('resume_id'))->toBe($first->id);
});

test('a candidate cannot send someone else\'s CV with an application', function () {
    $candidate = User::factory()->create();
    $foreignCv = Resume::factory()->initialized()->create();

    $this->actingAs($candidate)
        ->post(route('jobs.apply', $this->job->id), ['resume_id' => $foreignCv->id])
        ->assertSessionHasErrors('resume_id');

    expect(JobApplication::count())->toBe(0);
});

test('a company account cannot apply, and a closed posting cannot be applied to', function () {
    $company = User::factory()->company()->create();
    $resume = Resume::factory()->initialized()->create(['user_id' => $company->id]);

    $this->actingAs($company)
        ->post(route('jobs.apply', $this->job->id), ['resume_id' => $resume->id])
        ->assertForbidden();

    $closed = JobPost::factory()->for($this->company)->closed()->create();
    $candidate = User::factory()->create();
    $own = Resume::factory()->initialized()->create(['user_id' => $candidate->id]);

    $this->actingAs($candidate)
        ->post(route('jobs.apply', $closed->id), ['resume_id' => $own->id])
        ->assertNotFound();

    expect(JobApplication::count())->toBe(0);
});
