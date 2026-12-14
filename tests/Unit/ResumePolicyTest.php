<?php

use App\Models\Resume;
use App\Models\User;
use App\Policies\ResumePolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('only the owner can update or delete a CV', function () {
    $policy = new ResumePolicy;
    $resume = Resume::factory()->create();
    $other = User::factory()->create();
    $admin = User::factory()->admin()->create();

    expect($policy->update($resume->user, $resume))->toBeTrue()
        ->and($policy->delete($resume->user, $resume))->toBeTrue()
        ->and($policy->update($other, $resume))->toBeFalse()
        ->and($policy->delete($other, $resume))->toBeFalse()
        ->and($policy->update($admin, $resume))->toBeFalse()
        ->and($policy->view($admin, $resume))->toBeTrue()
        ->and($policy->view($other, $resume))->toBeFalse();
});

test('only candidates can create CVs, up to the limit', function () {
    $policy = new ResumePolicy;
    config(['resumes.max_per_user' => 1]);

    $person = User::factory()->create();
    expect($policy->create($person))->toBeTrue()
        ->and($policy->create(User::factory()->company()->create()))->toBeFalse()
        ->and($policy->create(User::factory()->admin()->create()))->toBeFalse();

    Resume::factory()->for($person)->create();
    expect($policy->create($person))->toBeFalse();
});
