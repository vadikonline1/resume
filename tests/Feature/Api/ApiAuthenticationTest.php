<?php

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\JobPost;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->company()->create();
    $this->company = Company::factory()->withOwner($this->owner)->create();
});

test('the company API needs a token', function () {
    $this->getJson('/api/v1/jobs')->assertUnauthorized()->assertJsonStructure(['message']);
});

test('an unknown token is rejected', function () {
    $this->getJson('/api/v1/jobs', apiAuth('1|not-a-real-token'))->assertUnauthorized();
});

test('a revoked token stops working at once', function () {
    $plain = companyApiToken($this->owner, $this->company);

    $this->getJson('/api/v1/jobs', apiAuth($plain))->assertOk();

    $this->owner->tokens()->delete();

    $this->getJson('/api/v1/jobs', apiAuth($plain))->assertUnauthorized();
});

test('a token that is not linked to a company is forbidden', function () {
    $created = $this->owner->createToken('orphan', ['jobs:read']);

    $this->getJson('/api/v1/jobs', apiAuth($created->plainTextToken))
        ->assertForbidden()
        ->assertJsonPath('message', 'Tokenul nu este legat de o companie.');
});

test('a token stops working when its user leaves the company', function () {
    $member = User::factory()->company()->create();
    $this->company->members()->attach($member, ['role' => CompanyRole::Member->value]);
    $plain = companyApiToken($member, $this->company, ['jobs:read']);

    $this->getJson('/api/v1/jobs', apiAuth($plain))->assertOk();

    $this->company->members()->detach($member);

    $this->getJson('/api/v1/jobs', apiAuth($plain))->assertForbidden();
});

test('a suspended user cannot use the token', function () {
    $plain = companyApiToken($this->owner, $this->company);
    $this->owner->forceFill(['suspended_at' => now()])->save();

    $this->getJson('/api/v1/jobs', apiAuth($plain))
        ->assertForbidden()
        ->assertJsonPath('message', 'Contul este suspendat.');
});

test('a token never reaches jobs of another company', function () {
    $otherOwner = User::factory()->company()->create();
    $other = Company::factory()->withOwner($otherOwner)->create();
    $otherJob = JobPost::factory()->for($other)->create();
    $plain = companyApiToken($this->owner, $this->company);

    $this->getJson('/api/v1/jobs/'.$otherJob->id, apiAuth($plain))->assertNotFound();
    $this->putJson('/api/v1/jobs/'.$otherJob->id, ['title' => 'Hacked'], apiAuth($plain))->assertNotFound();
    $this->deleteJson('/api/v1/jobs/'.$otherJob->id, [], apiAuth($plain))->assertNotFound();

    expect($otherJob->fresh()->trashed())->toBeFalse()
        ->and($otherJob->fresh()->getTranslation('title', 'ro', false))->not->toBe('Hacked');
});
