<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('creează contul de administrator din configurație', function () {
    config(['admin.name' => 'Admin', 'admin.email' => 'Admin@Example.com', 'admin.password' => 'o-parola-sigura-123']);

    $this->artisan('app:ensure-admin')->assertSuccessful();

    $admin = User::where('email', 'admin@example.com')->sole();
    expect($admin->role)->toBe(UserRole::Admin)
        ->and($admin->isAdmin())->toBeTrue()
        ->and($admin->email_verified_at)->not->toBeNull()
        ->and(Hash::check('o-parola-sigura-123', $admin->password))->toBeTrue();
});

test('este idempotentă și nu schimbă parola unui cont existent', function () {
    config(['admin.email' => 'admin@example.com', 'admin.password' => 'o-parola-sigura-123']);
    $this->artisan('app:ensure-admin')->assertSuccessful();

    config(['admin.password' => 'alta-parola-sigura-456']);
    $this->artisan('app:ensure-admin')->assertSuccessful();

    expect(User::where('email', 'admin@example.com')->count())->toBe(1)
        ->and(Hash::check('o-parola-sigura-123', User::where('email', 'admin@example.com')->sole()->password))->toBeTrue();
});

test('resetează parola cu --reset-password', function () {
    config(['admin.email' => 'admin@example.com', 'admin.password' => 'o-parola-sigura-123']);
    $this->artisan('app:ensure-admin')->assertSuccessful();

    config(['admin.password' => 'alta-parola-sigura-456']);
    $this->artisan('app:ensure-admin', ['--reset-password' => true])->assertSuccessful();

    expect(Hash::check('alta-parola-sigura-456', User::where('email', 'admin@example.com')->sole()->password))->toBeTrue();
});

test('promovează la admin un utilizator existent cu același email', function () {
    $user = User::factory()->create(['email' => 'admin@example.com']);
    expect($user->fresh()->role)->toBe(UserRole::Person);

    config(['admin.email' => 'admin@example.com', 'admin.password' => null]);
    $this->artisan('app:ensure-admin')->assertSuccessful();

    expect($user->fresh()->isAdmin())->toBeTrue();
});

test('nu face nimic când ADMIN_EMAIL lipsește', function () {
    config(['admin.email' => null]);

    $this->artisan('app:ensure-admin')->assertSuccessful();

    expect(User::count())->toBe(0);
});

test('eșuează la parolă prea scurtă sau email invalid', function () {
    config(['admin.email' => 'admin@example.com', 'admin.password' => 'scurta']);
    $this->artisan('app:ensure-admin')->assertFailed();

    config(['admin.email' => 'nu-e-email', 'admin.password' => 'o-parola-sigura-123']);
    $this->artisan('app:ensure-admin')->assertFailed();

    expect(User::count())->toBe(0);
});

test('utilizatorii noi primesc implicit rolul person', function () {
    expect(User::factory()->create()->role)->toBe(UserRole::Person);
});
