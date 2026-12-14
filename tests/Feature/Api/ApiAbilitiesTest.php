<?php

use App\Models\Company;
use App\Models\JobPost;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->company()->create();
    $this->company = Company::factory()->withOwner($this->owner)->create();
    $this->job = JobPost::factory()->for($this->company)->create();
});

test('a read-only token can list and show jobs', function () {
    $plain = companyApiToken($this->owner, $this->company, ['jobs:read']);

    $this->getJson('/api/v1/jobs', apiAuth($plain))->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/jobs/'.$this->job->id, apiAuth($plain))->assertOk()->assertJsonPath('data.id', $this->job->id);
});

test('a read-only token cannot create, update or delete', function () {
    $plain = companyApiToken($this->owner, $this->company, ['jobs:read']);

    $this->postJson('/api/v1/jobs', ['title' => 'Nou', 'description' => 'Text'], apiAuth($plain))->assertForbidden();
    $this->putJson('/api/v1/jobs/'.$this->job->id, ['location' => 'Chișinău'], apiAuth($plain))->assertForbidden();
    $this->deleteJson('/api/v1/jobs/'.$this->job->id, [], apiAuth($plain))->assertForbidden();
    $this->putJson('/api/v1/jobs/by-external/abc', ['title' => 'X', 'description' => 'Y'], apiAuth($plain))->assertForbidden();

    expect(JobPost::count())->toBe(1);
});

test('a write token can create and update, and the response says so', function () {
    $plain = companyApiToken($this->owner, $this->company, ['jobs:write']);

    $this->postJson('/api/v1/jobs', ['title' => 'Nou', 'description' => 'Text'], apiAuth($plain))->assertCreated();
    $this->putJson('/api/v1/jobs/'.$this->job->id, ['location' => 'Chișinău'], apiAuth($plain))->assertOk();

    expect(JobPost::count())->toBe(2)
        ->and($this->job->fresh()->location)->toBe('Chișinău');
});
