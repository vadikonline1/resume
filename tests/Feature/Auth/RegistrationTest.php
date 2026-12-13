<?php

use App\Enums\CompanyRole;
use App\Enums\UserRole;
use App\Models\User;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('new users can register', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'account_type' => 'person',
    ]);

    $response->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();
    expect(User::firstWhere('email', 'test@example.com')->role)->toBe(UserRole::Person);
});

test('registration screen offers the account type choice', function () {
    $this->get(route('register'))
        ->assertOk()
        ->assertSee('data-test="account-type-person"', false)
        ->assertSee('data-test="account-type-company"', false);
});

test('companies can register and become owners of their company', function () {
    $this->post(route('register.store'), [
        'name' => 'Ana Popescu',
        'email' => 'ana@acme.test',
        'password' => 'password',
        'password_confirmation' => 'password',
        'account_type' => 'company',
        'company_name' => 'Acme SRL',
    ])->assertSessionHasNoErrors();

    $user = User::firstWhere('email', 'ana@acme.test');

    expect($user->role)->toBe(UserRole::Company)
        ->and($user->company()?->name)->toBe('Acme SRL')
        ->and($user->company()?->slug)->toBe('acme-srl')
        ->and($user->companyRole())->toBe(CompanyRole::Owner)
        ->and($user->company()?->isVerified())->toBeFalse();
});

test('company registration requires a company name', function () {
    $this->post(route('register.store'), [
        'name' => 'Ana',
        'email' => 'ana@acme.test',
        'password' => 'password',
        'password_confirmation' => 'password',
        'account_type' => 'company',
    ])->assertSessionHasErrors('company_name');

    $this->assertGuest();
});

test('the account type is required and admin cannot be chosen', function (?string $type) {
    $this->post(route('register.store'), array_filter([
        'name' => 'Eve',
        'email' => 'eve@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'account_type' => $type,
    ]))->assertSessionHasErrors('account_type');

    expect(User::where('email', 'eve@example.com')->exists())->toBeFalse();
})->with([null, 'admin', 'superuser']);

test('the interface language is saved on the new account', function () {
    $this->withHeader('Accept-Language', 'ru-RU,ru;q=0.9')
        ->post(route('register.store'), [
            'name' => 'Ivan',
            'email' => 'ivan@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'account_type' => 'person',
        ])->assertSessionHasNoErrors();

    expect(User::firstWhere('email', 'ivan@example.com')->locale)->toBe('ru');
});
