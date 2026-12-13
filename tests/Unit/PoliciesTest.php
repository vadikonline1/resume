<?php

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

test('company policy follows the company roles', function () {
    $owner = User::factory()->company()->create();
    $member = User::factory()->company()->create();
    $outsider = User::factory()->company()->create();
    $admin = User::factory()->admin()->create();
    $company = Company::factory()->withOwner($owner)->create();
    $company->members()->attach($member, ['role' => CompanyRole::Member->value]);

    expect($owner->can('view', $company))->toBeTrue()
        ->and($owner->can('update', $company))->toBeTrue()
        ->and($owner->can('manageMembers', $company))->toBeTrue()
        ->and($owner->can('verify', $company))->toBeFalse()
        ->and($member->can('view', $company))->toBeTrue()
        ->and($member->can('update', $company))->toBeFalse()
        ->and($outsider->can('view', $company))->toBeFalse()
        ->and($outsider->can('create', Company::class))->toBeTrue()
        ->and($owner->can('create', Company::class))->toBeFalse()
        ->and($admin->can('update', $company))->toBeTrue()
        ->and($admin->can('verify', $company))->toBeTrue()
        ->and($admin->can('delete', $company))->toBeTrue()
        ->and($admin->can('create', Company::class))->toBeFalse();
});

test('user policy protects the admin own account', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    expect($admin->can('changeRole', $user))->toBeTrue()
        ->and($admin->can('changeRole', $admin))->toBeFalse()
        ->and($admin->can('suspend', $admin))->toBeFalse()
        ->and($user->can('changeRole', $admin))->toBeFalse()
        ->and($user->can('viewAny', User::class))->toBeFalse();
});
