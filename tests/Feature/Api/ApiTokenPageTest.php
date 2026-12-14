<?php

use App\Enums\CompanyRole;
use App\Models\ApiToken;
use App\Models\Company;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->owner = User::factory()->company()->create();
    $this->company = Company::factory()->withOwner($this->owner)->create();
});

test('an owner creates a token that works for the API and is shown once', function () {
    $component = Livewire::actingAs($this->owner)
        ->test('pages::company.api-tokens')
        ->set('name', 'ATS producție')
        ->call('createToken')
        ->assertHasNoErrors();

    $token = ApiToken::query()->sole();

    expect($token->name)->toBe('ATS producție')
        ->and($token->abilities)->toEqual(['jobs:read', 'jobs:write'])
        ->and($token->company_id)->toBe($this->company->id);

    $html = $component->html();
    preg_match('/<input[^>]*data-test="api-token-value"[^>]*>/', $html, $tag);
    preg_match('/value="([^"]+)"/', $tag[0] ?? '', $matches);

    expect($matches)->toHaveKey(1);

    $plain = html_entity_decode($matches[1]);

    $this->getJson('/api/v1/jobs', ['Authorization' => 'Bearer '.$plain, 'Accept' => 'application/json'])->assertOk();

    // La următoarea interacțiune tokenul nu mai apare în pagină.
    $component->call('revoke', $token->id);

    expect($component->html())->not->toContain('api-token-value');
});

test('the plain token is not shown again after the page is reloaded', function () {
    Livewire::actingAs($this->owner)
        ->test('pages::company.api-tokens')
        ->set('name', 'Doar o dată')
        ->call('createToken');

    $this->actingAs($this->owner)
        ->get(route('company.api-tokens'))
        ->assertOk()
        ->assertSee('Doar o dată')
        ->assertDontSee('data-test="api-token-plain"', false);
});

test('a token can be restricted to read-only access', function () {
    Livewire::actingAs($this->owner)
        ->test('pages::company.api-tokens')
        ->set('name', 'Doar citire')
        ->set('canWrite', false)
        ->call('createToken')
        ->assertHasNoErrors();

    expect(ApiToken::query()->sole()->abilities)->toEqual(['jobs:read']);
});

test('a token needs at least one permission', function () {
    Livewire::actingAs($this->owner)
        ->test('pages::company.api-tokens')
        ->set('name', 'Fără drepturi')
        ->set('canRead', false)
        ->set('canWrite', false)
        ->call('createToken')
        ->assertHasErrors(['canRead']);

    expect(ApiToken::count())->toBe(0);
});

test('the token name is required', function () {
    Livewire::actingAs($this->owner)
        ->test('pages::company.api-tokens')
        ->set('name', '')
        ->call('createToken')
        ->assertHasErrors(['name' => 'required']);
});

test('revoking a token stops the integration at once', function () {
    $plain = companyApiToken($this->owner, $this->company);
    $token = ApiToken::query()->sole();

    Livewire::actingAs($this->owner)
        ->test('pages::company.api-tokens')
        ->call('revoke', $token->id);

    expect(ApiToken::count())->toBe(0);

    $this->getJson('/api/v1/jobs', ['Authorization' => 'Bearer '.$plain])->assertUnauthorized();
});

test('a member cannot see or manage the company tokens', function () {
    $member = User::factory()->company()->create();
    $this->company->members()->attach($member, ['role' => CompanyRole::Member->value]);
    $token = companyApiToken($this->owner, $this->company);

    $this->actingAs($member)->get(route('company.api-tokens'))->assertForbidden();

    Livewire::actingAs($member)
        ->test('pages::company.api-tokens')
        ->call('createToken')
        ->assertForbidden();

    expect(ApiToken::count())->toBe(1)
        ->and($token)->not->toBeEmpty();
});

test('a user without a company cannot open the page', function () {
    $this->actingAs(User::factory()->company()->create())
        ->get(route('company.api-tokens'))
        ->assertRedirect(route('company.profile'));
});

test('the documentation is public', function () {
    $this->getJson('/docs/api.json')->assertOk();
});
