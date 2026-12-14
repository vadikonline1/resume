<?php

use App\Enums\JobStatus;
use App\Models\Company;
use App\Models\JobPost;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->company()->create();
    $this->company = Company::factory()->withOwner($this->owner)->create();
    $this->token = companyApiToken($this->owner, $this->company);
    $this->body = [
        'title' => ['ro' => 'Analist de date', 'en' => 'Data analyst'],
        'description' => ['ro' => 'Descriere'],
        'location' => 'Chișinău',
        'status' => 'published',
    ];
});

test('the first upsert creates the job and the second one updates it', function () {
    $this->putJson('/api/v1/jobs/by-external/ATS-7', $this->body, apiAuth($this->token))
        ->assertCreated()
        ->assertJsonPath('data.external_id', 'ATS-7')
        ->assertJsonPath('data.status', 'published');

    $this->putJson('/api/v1/jobs/by-external/ATS-7', ['title' => ['ro' => 'Analist senior'], 'description' => ['ro' => 'Descriere'], 'status' => 'published'], apiAuth($this->token))
        ->assertOk()
        ->assertJsonPath('data.title.ro', 'Analist senior');

    expect(JobPost::count())->toBe(1);
});

test('repeating the same upsert is idempotent and does not extend the expiry', function () {
    $first = $this->putJson('/api/v1/jobs/by-external/ATS-8', $this->body, apiAuth($this->token))->assertCreated();
    $id = $first->json('data.id');
    $expiresAt = JobPost::find($id)->expires_at;

    $this->travel(5)->days();

    $this->putJson('/api/v1/jobs/by-external/ATS-8', $this->body, apiAuth($this->token))
        ->assertOk()
        ->assertJsonPath('data.id', $id);

    $this->putJson('/api/v1/jobs/by-external/ATS-8', $this->body, apiAuth($this->token))->assertOk();

    $job = JobPost::find($id);

    expect(JobPost::count())->toBe(1)
        ->and($job->status)->toBe(JobStatus::Published)
        ->and($job->expires_at->equalTo($expiresAt))->toBeTrue();
});

test('an upsert replaces the whole job, so omitted optional fields are cleared', function () {
    $this->putJson('/api/v1/jobs/by-external/ATS-9', $this->body + ['salary_min' => 1000, 'salary_max' => 1500, 'currency' => 'EUR'], apiAuth($this->token))->assertCreated();

    $this->putJson('/api/v1/jobs/by-external/ATS-9', ['title' => ['ro' => 'Analist'], 'description' => ['ro' => 'Descriere']], apiAuth($this->token))
        ->assertOk()
        ->assertJsonPath('data.location', null)
        ->assertJsonPath('data.salary', null)
        ->assertJsonPath('data.status', 'published');
});

test('an external id in the body is ignored, the path wins', function () {
    $this->putJson('/api/v1/jobs/by-external/PATH-1', $this->body + ['external_id' => 'BODY-1'], apiAuth($this->token))
        ->assertCreated()
        ->assertJsonPath('data.external_id', 'PATH-1');

    expect(JobPost::query()->where('external_id', 'BODY-1')->exists())->toBeFalse();
});

test('an upsert restores a job that was deleted from the company', function () {
    $this->putJson('/api/v1/jobs/by-external/ATS-10', $this->body, apiAuth($this->token))->assertCreated();
    JobPost::query()->where('external_id', 'ATS-10')->delete();

    $this->putJson('/api/v1/jobs/by-external/ATS-10', $this->body, apiAuth($this->token))->assertOk();

    expect(JobPost::query()->where('external_id', 'ATS-10')->whereNull('deleted_at')->exists())->toBeTrue();
});

test('the same external id can be used by two companies', function () {
    $otherOwner = User::factory()->company()->create();
    $other = Company::factory()->withOwner($otherOwner)->create();

    $this->putJson('/api/v1/jobs/by-external/SHARED', $this->body, apiAuth($this->token))->assertCreated();
    $this->putJson('/api/v1/jobs/by-external/SHARED', $this->body, apiAuth(companyApiToken($otherOwner, $other)))->assertCreated();

    expect(JobPost::where('external_id', 'SHARED')->count())->toBe(2);
});

test('an upsert without the required Romanian text is a 422', function () {
    $this->putJson('/api/v1/jobs/by-external/ATS-11', ['title' => ['en' => 'Only English'], 'description' => ['ro' => 'Text']], apiAuth($this->token))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title.ro']);

    expect(JobPost::count())->toBe(0);
});
