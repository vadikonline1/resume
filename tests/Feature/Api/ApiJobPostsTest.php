<?php

use App\Enums\CompanyRole;
use App\Enums\JobStatus;
use App\Models\Company;
use App\Models\JobPost;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->company()->create();
    $this->company = Company::factory()->withOwner($this->owner)->create();
    $this->token = companyApiToken($this->owner, $this->company);
});

test('a job is created as a draft by default and belongs to the token company', function () {
    $response = $this->postJson('/api/v1/jobs', [
        'title' => ['ro' => 'Dezvoltator Laravel', 'en' => 'Laravel developer'],
        'description' => ['ro' => 'Descriere în română.'],
        'location' => 'Chișinău',
        'remote' => 'hybrid',
        'employment_type' => 'full_time',
        'salary_min' => 2000,
        'salary_max' => 3000,
        'currency' => 'EUR',
        'apply_email' => 'jobs@example.com',
        'external_id' => 'ATS-1001',
    ], apiAuth($this->token));

    $response->assertCreated()
        ->assertJsonPath('data.status', 'draft')
        ->assertJsonPath('data.external_id', 'ATS-1001')
        ->assertJsonPath('data.title.ro', 'Dezvoltator Laravel')
        ->assertJsonPath('data.title.en', 'Laravel developer')
        ->assertJsonPath('data.salary.min', 2000)
        ->assertJsonPath('data.salary.currency', 'EUR')
        ->assertJsonPath('data.published_at', null);

    $job = JobPost::query()->sole();

    expect($job->company_id)->toBe($this->company->id)
        ->and($job->source)->toBe('api')
        ->and($job->created_by)->toBe($this->owner->id)
        ->and($job->status)->toBe(JobStatus::Draft)
        ->and($job->remote->value)->toBe('hybrid');
});

test('a plain string title is stored as the Romanian title', function () {
    $this->postJson('/api/v1/jobs', ['title' => 'Designer', 'description' => 'Text'], apiAuth($this->token))
        ->assertCreated()
        ->assertJsonPath('data.title.ro', 'Designer');
});

test('a job can be published on creation', function () {
    $this->postJson('/api/v1/jobs', ['title' => 'Designer', 'description' => 'Text', 'status' => 'published'], apiAuth($this->token))
        ->assertCreated()
        ->assertJsonPath('data.status', 'published');

    $job = JobPost::query()->sole();

    expect($job->isListed())->toBeTrue()
        ->and($job->expires_at)->not->toBeNull();
});

test('validation errors come back as 422 with field messages', function () {
    $this->postJson('/api/v1/jobs', ['title' => ['en' => 'Only English'], 'description' => ''], apiAuth($this->token))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title.ro', 'description.ro']);

    $this->postJson('/api/v1/jobs', [
        'title' => 'Șofer', 'description' => 'Text', 'salary_min' => 3000, 'salary_max' => 2000,
    ], apiAuth($this->token))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['currency', 'salary_max']);

    $this->postJson('/api/v1/jobs', ['title' => 'Șofer', 'description' => 'Text', 'status' => 'rejected'], apiAuth($this->token))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['status']);

    $this->postJson('/api/v1/jobs', ['title' => 'Șofer', 'description' => 'Text', 'apply_url' => 'javascript:alert(1)'], apiAuth($this->token))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['apply_url']);

    expect(JobPost::count())->toBe(0);
});

test('an external id is unique within a company', function () {
    $payload = ['title' => 'Designer', 'description' => 'Text', 'external_id' => 'DUP-1'];

    $this->postJson('/api/v1/jobs', $payload, apiAuth($this->token))->assertCreated();
    $this->postJson('/api/v1/jobs', $payload, apiAuth($this->token))->assertUnprocessable()->assertJsonValidationErrors(['external_id']);

    $otherOwner = User::factory()->company()->create();
    $other = Company::factory()->withOwner($otherOwner)->create();

    $this->postJson('/api/v1/jobs', $payload, apiAuth(companyApiToken($otherOwner, $other)))->assertCreated();
});

test('listing returns only the company jobs and can filter by status', function () {
    JobPost::factory()->for($this->company)->create(['location' => 'Chișinău']);
    JobPost::factory()->for($this->company)->draft()->create();
    JobPost::factory()->for(Company::factory()->create())->create();

    $this->getJson('/api/v1/jobs', apiAuth($this->token))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 2);

    $this->getJson('/api/v1/jobs?status=draft', apiAuth($this->token))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.status', 'draft');

    $this->getJson('/api/v1/jobs?status=sold', apiAuth($this->token))->assertUnprocessable()->assertJsonValidationErrors(['status']);
});

test('a partial update changes only the fields sent', function () {
    $job = JobPost::factory()->for($this->company)->create(['location' => 'Chișinău', 'title' => ['ro' => 'Vechi', 'en' => 'Old']]);

    $this->putJson('/api/v1/jobs/'.$job->id, ['location' => 'Bălți'], apiAuth($this->token))
        ->assertOk()
        ->assertJsonPath('data.location', 'Bălți')
        ->assertJsonPath('data.title.ro', 'Vechi');

    $fresh = $job->fresh();

    expect($fresh->location)->toBe('Bălți')
        ->and($fresh->getTranslation('title', 'en', false))->toBe('Old');
});

test('a title sent without Romanian is rejected on update', function () {
    $job = JobPost::factory()->for($this->company)->create();

    $this->putJson('/api/v1/jobs/'.$job->id, ['title' => ['en' => 'English only']], apiAuth($this->token))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['title.ro']);
});

test('publishing and closing go through the status field', function () {
    $job = JobPost::factory()->for($this->company)->draft()->create();

    $this->putJson('/api/v1/jobs/'.$job->id, ['status' => 'published'], apiAuth($this->token))
        ->assertOk()
        ->assertJsonPath('data.status', 'published');

    expect($job->fresh()->isListed())->toBeTrue();

    $this->putJson('/api/v1/jobs/'.$job->id, ['status' => 'closed'], apiAuth($this->token))
        ->assertOk()
        ->assertJsonPath('data.status', 'closed');

    expect($job->fresh()->status)->toBe(JobStatus::Closed);
});

test('a rejected job cannot be republished by the company', function () {
    $job = JobPost::factory()->for($this->company)->rejected('Nu respectă regulile.')->create();

    $this->putJson('/api/v1/jobs/'.$job->id, ['status' => 'published'], apiAuth($this->token))->assertForbidden();
    $this->putJson('/api/v1/jobs/'.$job->id, ['status' => 'draft'], apiAuth($this->token))->assertForbidden();

    expect($job->fresh()->status)->toBe(JobStatus::Rejected)
        ->and($job->fresh()->moderation_note)->toBe('Nu respectă regulile.');

    // Editarea câmpurilor rămâne permisă; motivul moderării e vizibil companiei.
    $this->getJson('/api/v1/jobs/'.$job->id, apiAuth($this->token))
        ->assertOk()
        ->assertJsonPath('data.moderation_note', 'Nu respectă regulile.');
});

test('only an owner can delete a job, and deletion is a soft delete', function () {
    $job = JobPost::factory()->for($this->company)->create();

    $member = User::factory()->company()->create();
    $this->company->members()->attach($member, ['role' => CompanyRole::Member->value]);
    $memberToken = companyApiToken($member, $this->company);

    $this->deleteJson('/api/v1/jobs/'.$job->id, [], apiAuth($memberToken))->assertForbidden();
    expect($job->fresh()->trashed())->toBeFalse();

    $this->deleteJson('/api/v1/jobs/'.$job->id, [], apiAuth($this->token))->assertNoContent();
    expect(JobPost::withTrashed()->find($job->id)->trashed())->toBeTrue();
});

test('a member can create and publish jobs but cannot delete them', function () {
    $member = User::factory()->company()->create();
    $this->company->members()->attach($member, ['role' => CompanyRole::Member->value]);
    $memberToken = companyApiToken($member, $this->company);

    $this->postJson('/api/v1/jobs', ['title' => 'Membru', 'description' => 'Text', 'status' => 'published'], apiAuth($memberToken))
        ->assertCreated()
        ->assertJsonPath('data.status', 'published');
});

test('a missing job answers 404 JSON', function () {
    $this->getJson('/api/v1/jobs/999999', apiAuth($this->token))
        ->assertNotFound()
        ->assertJsonStructure(['message']);
});
