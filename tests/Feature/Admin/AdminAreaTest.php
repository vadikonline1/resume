<?php

use App\Enums\UserRole;
use App\Models\Company;
use App\Models\User;
use Livewire\Livewire;

test('only administrators can open the admin area', function (string $role, int $status) {
    $user = User::factory()->create(['role' => $role]);

    foreach (['admin.index', 'admin.users', 'admin.companies'] as $route) {
        $this->actingAs($user)->get(route($route))->assertStatus($status);
    }
})->with([
    'person' => ['person', 403],
    'company' => ['company', 403],
    'admin' => ['admin', 200],
]);

test('guests are sent to login from the admin area', function () {
    $this->get(route('admin.index'))->assertRedirect(route('login'));
});

test('admin navigation is shown only to administrators', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('dashboard'))
        ->assertSee('data-test="nav-admin"', false)
        ->assertSee('data-test="dashboard-admin"', false);

    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertDontSee('data-test="nav-admin"', false)
        ->assertDontSee('data-test="nav-company"', false)
        ->assertSee('data-test="dashboard-person"', false);

    $this->actingAs(User::factory()->company()->create())
        ->get(route('dashboard'))
        ->assertSee('data-test="nav-company"', false)
        ->assertSee('data-test="dashboard-company"', false);
});

test('admins can search and filter users', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->create(['name' => 'Maria Ionescu']);
    User::factory()->company()->create(['name' => 'Firm Owner']);

    Livewire::actingAs($admin)
        ->test('pages::admin.users')
        ->set('search', 'maria')
        ->assertSee('Maria Ionescu')
        ->assertDontSee('Firm Owner')
        ->set('search', '')
        ->set('role', 'company')
        ->assertSee('Firm Owner')
        ->assertDontSee('Maria Ionescu');
});

test('admins can change roles of other users but not their own', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    Livewire::actingAs($admin)
        ->test('pages::admin.users')
        ->call('changeRole', $user->id, 'company');

    expect($user->fresh()->role)->toBe(UserRole::Company);

    Livewire::actingAs($admin)
        ->test('pages::admin.users')
        ->call('changeRole', $admin->id, 'person')
        ->assertForbidden();

    expect($admin->fresh()->role)->toBe(UserRole::Admin);
});

test('suspended users are logged out and cannot use the app', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    Livewire::actingAs($admin)
        ->test('pages::admin.users')
        ->call('toggleSuspension', $user->id);

    expect($user->fresh()->isSuspended())->toBeTrue();

    $this->actingAs($user->fresh())
        ->get(route('dashboard'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('status');

    $this->assertGuest();

    Livewire::actingAs($admin)
        ->test('pages::admin.users')
        ->call('toggleSuspension', $user->id);

    expect($user->fresh()->isSuspended())->toBeFalse();
});

test('admins cannot suspend themselves', function () {
    $admin = User::factory()->admin()->create();

    Livewire::actingAs($admin)
        ->test('pages::admin.users')
        ->call('toggleSuspension', $admin->id)
        ->assertForbidden();
});

test('admins can verify, edit and delete companies', function () {
    $admin = User::factory()->admin()->create();
    $company = Company::factory()->withOwner()->create(['name' => 'Acme']);

    Livewire::actingAs($admin)
        ->test('pages::admin.companies')
        ->set('status', 'pending')
        ->assertSee('Acme')
        ->call('toggleVerification', $company->id)
        ->set('status', 'pending')
        ->assertDontSee('Acme');

    expect($company->fresh()->isVerified())->toBeTrue();

    $this->actingAs($admin)->get(route('admin.companies.show', $company))->assertOk()->assertSee('Acme');

    Livewire::actingAs($admin)
        ->test('pages::admin.company', ['company' => $company])
        ->set('form.city', 'Bălți')
        ->call('save')
        ->assertHasNoErrors()
        ->call('delete')
        ->assertRedirect(route('admin.companies'));

    expect(Company::count())->toBe(0)
        ->and(User::where('role', UserRole::Company)->count())->toBe(1);
});

test('non admins cannot use admin actions', function () {
    $user = User::factory()->company()->create();
    $company = Company::factory()->withOwner($user)->create();

    Livewire::actingAs($user)->test('pages::admin.users')->assertForbidden();
    Livewire::actingAs($user)->test('pages::admin.company', ['company' => $company])->call('toggleVerification')->assertForbidden();

    expect($company->fresh()->isVerified())->toBeFalse();
});
