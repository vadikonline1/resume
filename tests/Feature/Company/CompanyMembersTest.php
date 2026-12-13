<?php

use App\Enums\CompanyRole;
use App\Enums\UserRole;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\User;
use App\Notifications\CompanyInvitationNotification;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->owner = User::factory()->company()->create(['name' => 'Owner']);
    $this->company = Company::factory()->withOwner($this->owner)->create(['name' => 'Acme']);
});

function inviteToken(Company $company, string $email): string
{
    $invitation = $company->invitations()->firstOrNew(['email' => $email]);
    $token = $invitation->refreshToken();
    $invitation->save();

    return $token;
}

test('owners can invite members by email', function () {
    Notification::fake();

    Livewire::actingAs($this->owner)
        ->test('pages::company.members')
        ->set('email', 'New@Example.com')
        ->call('invite')
        ->assertHasNoErrors();

    $invitation = $this->company->invitations()->sole();

    expect($invitation->email)->toBe('new@example.com')
        ->and($invitation->role)->toBe(CompanyRole::Member)
        ->and(strlen($invitation->token))->toBe(64);

    Notification::assertSentTo(
        new AnonymousNotifiable,
        CompanyInvitationNotification::class,
        fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'new@example.com'
            && CompanyInvitation::findByPlainToken($notification->token)?->is($invitation),
    );
});

test('existing members, admins and members of other companies cannot be invited', function () {
    Notification::fake();
    $admin = User::factory()->admin()->create();
    $other = User::factory()->company()->create();
    Company::factory()->withOwner($other)->create();

    foreach ([$this->owner->email, $admin->email, $other->email] as $email) {
        Livewire::actingAs($this->owner)
            ->test('pages::company.members')
            ->set('email', $email)
            ->call('invite')
            ->assertHasErrors('email');
    }

    Notification::assertNothingSent();
});

test('members cannot invite or remove people', function () {
    $member = User::factory()->company()->create();
    $this->company->members()->attach($member, ['role' => CompanyRole::Member->value]);

    $this->actingAs($member)->get(route('company.members'))->assertOk()->assertSee('Owner');

    Livewire::actingAs($member)
        ->test('pages::company.members')
        ->set('email', 'x@example.com')
        ->call('invite')
        ->assertForbidden();

    Livewire::actingAs($member)
        ->test('pages::company.members')
        ->call('removeMember', $this->owner->id)
        ->assertForbidden();
});

test('a logged in user with the invited email can accept', function () {
    $person = User::factory()->create(['email' => 'cand@example.com']);
    $token = inviteToken($this->company, 'cand@example.com');

    $this->actingAs($person)->get(route('invitations.show', $token))
        ->assertOk()
        ->assertSee('Acme')
        ->assertSee('data-test="invitation-accept"', false);

    Livewire::actingAs($person)
        ->test('pages::invitations.show', ['token' => $token])
        ->call('accept')
        ->assertRedirect(route('dashboard'));

    $person->refresh();

    expect($person->role)->toBe(UserRole::Company)
        ->and($person->company()?->is($this->company))->toBeTrue()
        ->and($person->companyRole())->toBe(CompanyRole::Member)
        ->and(CompanyInvitation::count())->toBe(0);
});

test('an invitation cannot be accepted with another email or after it expired', function () {
    $stranger = User::factory()->create();
    $token = inviteToken($this->company, 'someone@example.com');

    Livewire::actingAs($stranger)
        ->test('pages::invitations.show', ['token' => $token])
        ->call('accept')
        ->assertHasErrors('invitation');

    $invited = User::factory()->create(['email' => 'someone@example.com']);
    $this->travel(CompanyInvitation::VALID_DAYS + 1)->days();

    Livewire::actingAs($invited)
        ->test('pages::invitations.show', ['token' => $token])
        ->call('accept')
        ->assertHasErrors('invitation');

    expect($this->company->members()->count())->toBe(1);
});

test('invited guests can register straight into the company', function () {
    $token = inviteToken($this->company, 'new@example.com');

    $this->get(route('invitations.show', $token))
        ->assertOk()
        ->assertSee(route('register', ['invitation' => $token]), false);

    $this->get(route('register', ['invitation' => $token]))
        ->assertOk()
        ->assertSee('data-test="register-invitation"', false)
        ->assertDontSee('data-test="account-type-person"', false);

    $this->post(route('register.store'), [
        'name' => 'New Member',
        'email' => 'new@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'invitation' => $token,
    ])->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $user = User::firstWhere('email', 'new@example.com');

    expect($user->role)->toBe(UserRole::Company)
        ->and($user->hasVerifiedEmail())->toBeTrue()
        ->and($user->company()?->is($this->company))->toBeTrue()
        ->and(Company::count())->toBe(1);
});

test('an invitation token only works for the invited email at registration', function () {
    $token = inviteToken($this->company, 'new@example.com');

    $this->post(route('register.store'), [
        'name' => 'Intruder',
        'email' => 'intruder@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'invitation' => $token,
    ])->assertSessionHasErrors('email');

    expect(User::where('email', 'intruder@example.com')->exists())->toBeFalse();
});

test('owners can promote, demote and remove members but keep at least one owner', function () {
    $member = User::factory()->company()->create();
    $this->company->members()->attach($member, ['role' => CompanyRole::Member->value]);

    Livewire::actingAs($this->owner)
        ->test('pages::company.members')
        ->call('changeRole', $member->id, 'owner');

    expect($member->fresh()->companyRole())->toBe(CompanyRole::Owner);

    Livewire::actingAs($this->owner)
        ->test('pages::company.members')
        ->call('changeRole', $member->id, 'member')
        ->call('removeMember', $member->id);

    expect($this->company->members()->count())->toBe(1);

    // Singurul proprietar nu poate pleca și nu poate fi retrogradat.
    Livewire::actingAs($this->owner)
        ->test('pages::company.members')
        ->call('changeRole', $this->owner->id, 'member')
        ->call('leave');

    expect($this->owner->fresh()->companyRole())->toBe(CompanyRole::Owner);
});

test('members can leave the company', function () {
    $member = User::factory()->company()->create();
    $this->company->members()->attach($member, ['role' => CompanyRole::Member->value]);

    Livewire::actingAs($member)
        ->test('pages::company.members')
        ->call('leave')
        ->assertRedirect(route('dashboard'));

    expect($member->fresh()->company())->toBeNull();
});

test('unknown invitation tokens show a friendly page', function () {
    $this->get(route('invitations.show', 'nope'))
        ->assertOk()
        ->assertSee(__('Invitation not available'));
});
