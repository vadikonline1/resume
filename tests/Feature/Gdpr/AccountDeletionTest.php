<?php

use App\Actions\Account\DeleteAccount;
use App\Models\Company;
use App\Models\Resume;
use App\Models\User;
use Database\Seeders\DemoResumeSeeder;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(fn () => Storage::fake('local'));

test('deleting an account hides its CVs at once and deactivates the login', function () {
    $user = User::factory()->create(['email' => 'gone@example.com']);
    $resume = Resume::factory()->published()->for($user)->create();
    $user->createToken('telefon');
    $company = Company::factory()->create();
    $user->companies()->attach($company, ['role' => 'owner']);

    (new DeleteAccount)($user);

    expect(User::query()->where('email', 'gone@example.com')->exists())->toBeFalse();
    expect(User::withTrashed()->find($user->id)?->deleted_at)->not->toBeNull();
    expect(Resume::query()->find($resume->id))->toBeNull();
    expect(Resume::withTrashed()->find($resume->id))->not->toBeNull();
    expect($user->tokens()->count())->toBe(0);
    expect($user->companies()->count())->toBe(0);
    expect(Company::query()->find($company->id))->not->toBeNull();

    $this->get(route('resumes.public', ['locale' => 'ro', 'slug' => $resume->slug]))->assertNotFound();
});

test('a deleted account cannot sign in', function () {
    $user = User::factory()->create(['email' => 'closed@example.com']);

    (new DeleteAccount)($user);

    $this->post(route('login.store'), [
        'email' => 'closed@example.com',
        'password' => 'password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('the delete account form asks for the password and logs the user out', function () {
    $user = User::factory()->create(['email' => 'form@example.com']);
    $this->actingAs($user);

    Livewire::test('pages::settings.delete-user-modal')
        ->set('password', 'wrong-password')
        ->call('deleteUser')
        ->assertHasErrors(['password']);

    expect(User::query()->find($user->id))->not->toBeNull();

    Livewire::test('pages::settings.delete-user-modal')
        ->set('password', 'password')
        ->call('deleteUser');

    expect(User::query()->find($user->id))->toBeNull();
    expect(User::withTrashed()->find($user->id)?->deleted_at)->not->toBeNull();
    $this->assertGuest();
});

test('the purge removes accounts deactivated longer than the grace period, with their photos', function () {
    config(['gdpr.account_purge_after_days' => 30]);

    $old = User::factory()->create();
    $oldResume = Resume::factory()->for($old)->create();
    $oldResume->forceFill(['photo_path' => 'resume-photos/old.jpg'])->save();
    Storage::disk('local')->put('resume-photos/old.jpg', 'jpeg');
    $old->delete();
    User::withTrashed()->whereKey($old->id)->update(['deleted_at' => now()->subDays(31)]);

    $recent = User::factory()->create();
    Resume::factory()->for($recent)->create();
    $recent->delete();
    User::withTrashed()->whereKey($recent->id)->update(['deleted_at' => now()->subDays(29)]);

    $active = User::factory()->create();

    $this->artisan('accounts:purge')->assertSuccessful();

    expect(User::withTrashed()->find($old->id))->toBeNull();
    expect(Resume::withTrashed()->find($oldResume->id))->toBeNull();
    Storage::disk('local')->assertMissing('resume-photos/old.jpg');

    expect(User::withTrashed()->find($recent->id))->not->toBeNull();
    expect(Resume::withTrashed()->where('user_id', $recent->id)->count())->toBe(1);
    expect(User::query()->find($active->id))->not->toBeNull();
});

test('the purge period can be shortened for one run', function () {
    $user = User::factory()->create();
    $user->delete();
    User::withTrashed()->whereKey($user->id)->update(['deleted_at' => now()->subDays(3)]);

    $this->artisan('accounts:purge', ['--days' => 2])->assertSuccessful();

    expect(User::withTrashed()->find($user->id))->toBeNull();
});

test('the purge runs every day in the scheduler', function () {
    $this->artisan('schedule:list')
        ->expectsOutputToContain('accounts:purge')
        ->assertSuccessful();
});

test('the demo CV seeder can be used by the deletion tests', function () {
    $user = User::factory()->create();
    (new DemoResumeSeeder)->run($user);

    (new DeleteAccount)($user);

    expect(Resume::query()->where('user_id', $user->id)->count())->toBe(0);
});
