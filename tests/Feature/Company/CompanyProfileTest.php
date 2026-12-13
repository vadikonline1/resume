<?php

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\User;
use Livewire\Livewire;

function companyWithMember(CompanyRole $role = CompanyRole::Owner): array
{
    $user = User::factory()->company()->create();
    $company = Company::factory()->create(['name' => 'Acme']);
    $company->members()->attach($user, ['role' => $role->value]);

    return [$company, $user];
}

test('company owners can open and update the company profile', function () {
    [$company, $owner] = companyWithMember();

    $this->actingAs($owner)->get(route('company.profile'))->assertOk()->assertSee('Acme');

    Livewire::actingAs($owner)
        ->test('pages::company.profile')
        ->set('form.name', 'Acme Moldova')
        ->set('form.website', 'https://acme.test')
        ->set('form.tax_id', '1003600012345')
        ->set('form.size', '10-49')
        ->call('save')
        ->assertHasNoErrors();

    $company->refresh();

    expect($company->name)->toBe('Acme Moldova')
        ->and($company->website)->toBe('https://acme.test')
        ->and($company->tax_id)->toBe('1003600012345')
        ->and($company->size?->value)->toBe('10-49')
        ->and($company->legal_name)->toBeNull();
});

test('company profile validates the fields', function () {
    [, $owner] = companyWithMember();

    Livewire::actingAs($owner)
        ->test('pages::company.profile')
        ->set('form.name', '')
        ->set('form.website', 'not-a-url')
        ->set('form.size', 'huge')
        ->call('save')
        ->assertHasErrors(['form.name', 'form.website', 'form.size']);
});

test('company members can view but not edit the profile', function () {
    [$company, $member] = companyWithMember(CompanyRole::Member);

    $this->actingAs($member)->get(route('company.profile'))
        ->assertOk()
        ->assertSee('data-test="company-readonly"', false);

    Livewire::actingAs($member)
        ->test('pages::company.profile')
        ->set('form.name', 'Hacked')
        ->call('save')
        ->assertForbidden();

    expect($company->refresh()->name)->toBe('Acme');
});

test('a company account without a company can create one', function () {
    $user = User::factory()->company()->create();

    Livewire::actingAs($user)
        ->test('pages::company.profile')
        ->set('form.name', 'New Co')
        ->call('save')
        ->assertHasNoErrors();

    expect($user->fresh()->company()?->name)->toBe('New Co')
        ->and($user->fresh()->companyRole())->toBe(CompanyRole::Owner);
});

test('candidates and admins cannot open the company area', function (string $role) {
    $user = User::factory()->create(['role' => $role]);

    $this->actingAs($user)->get(route('company.profile'))->assertForbidden();
    $this->actingAs($user)->get(route('company.members'))->assertForbidden();
})->with(['person', 'admin']);

test('company slugs are unique', function () {
    $first = Company::factory()->create(['name' => 'Acme']);
    $second = Company::factory()->create(['name' => 'Acme']);

    expect($first->slug)->toBe('acme')->and($second->slug)->toBe('acme-2');
});
