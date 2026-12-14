<?php

use App\Enums\JobStatus;
use App\Models\Company;
use App\Models\JobPost;
use App\Models\User;
use App\Policies\JobPostPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->policy = new JobPostPolicy;
    $this->owner = User::factory()->company()->create();
    $this->company = Company::factory()->withOwner($this->owner)->create();
    $this->member = User::factory()->company()->create();
    $this->company->members()->attach($this->member, ['role' => 'member']);
    $this->outsider = User::factory()->company()->create();
    $this->admin = User::factory()->admin()->create();
    $this->job = JobPost::factory()->for($this->company)->create();
});

test('company members manage postings, only owners delete them', function () {
    expect($this->policy->update($this->owner, $this->job))->toBeTrue()
        ->and($this->policy->update($this->member, $this->job))->toBeTrue()
        ->and($this->policy->publish($this->member, $this->job))->toBeTrue()
        ->and($this->policy->close($this->member, $this->job))->toBeTrue()
        ->and($this->policy->delete($this->owner, $this->job))->toBeTrue()
        ->and($this->policy->delete($this->member, $this->job))->toBeFalse();
});

test('outsiders and other companies cannot touch a posting', function () {
    expect($this->policy->view($this->outsider, $this->job))->toBeFalse()
        ->and($this->policy->update($this->outsider, $this->job))->toBeFalse()
        ->and($this->policy->publish($this->outsider, $this->job))->toBeFalse()
        ->and($this->policy->delete($this->outsider, $this->job))->toBeFalse();
});

test('a rejected posting cannot be published by the company', function () {
    $job = JobPost::factory()->for($this->company)->rejected('Neclar')->create();

    expect($this->policy->publish($this->owner, $job))->toBeFalse()
        ->and($this->policy->update($this->owner, $job))->toBeTrue();
});

test('only published postings can be closed', function () {
    $draft = JobPost::factory()->for($this->company)->draft()->create();

    expect($this->policy->close($this->owner, $draft))->toBeFalse()
        ->and($this->policy->close($this->owner, $this->job))->toBeTrue();
});

test('only company accounts with a company create postings, and admins moderate', function () {
    expect($this->policy->create($this->owner))->toBeTrue()
        ->and($this->policy->create(User::factory()->create()))->toBeFalse()
        ->and($this->policy->create($this->admin))->toBeFalse()
        ->and($this->policy->create(User::factory()->company()->create()))->toBeFalse()
        ->and($this->policy->moderate($this->admin))->toBeTrue()
        ->and($this->policy->moderate($this->owner))->toBeFalse()
        ->and($this->policy->viewAny($this->admin))->toBeTrue();
});

test('a published posting is listed only until it expires', function () {
    expect($this->job->fresh()->isListed())->toBeTrue();

    $this->job->update(['expires_at' => now()->subMinute()]);
    expect($this->job->fresh()->isListed())->toBeFalse()
        ->and(JobPost::query()->listed()->count())->toBe(0);

    $draft = JobPost::factory()->for($this->company)->draft()->create();
    expect($draft->status)->toBe(JobStatus::Draft)->and($draft->isListed())->toBeFalse();
});
