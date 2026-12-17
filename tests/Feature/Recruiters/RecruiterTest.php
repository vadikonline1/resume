<?php

use App\Enums\RecruiterContactChannel;
use App\Enums\UserRole;
use App\Models\RecruiterMessage;
use App\Models\RecruiterProfile;
use App\Models\Resume;
use App\Models\User;
use App\Notifications\RecruiterMessageReceived;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;

/**
 * @param  array<string, mixed>  $profile
 * @return array{0: User, 1: RecruiterProfile}
 */
function recruiterWithPage(array $profile = []): array
{
    $user = User::factory()->create(['role' => UserRole::Recruiter, 'name' => 'Ana Popescu']);

    $record = RecruiterProfile::create(array_merge([
        'user_id' => $user->id,
        'slug' => 'ana-popescu',
        'headline' => 'Recrutor IT',
        'bio' => 'Caut dezvoltatori PHP.',
        'contacts' => [
            ['channel' => 'telegram', 'value' => '@anarecruit'],
            ['channel' => 'email', 'value' => 'ana@example.com'],
            ['channel' => 'linkedin', 'value' => 'https://www.linkedin.com/in/ana'],
            ['channel' => 'other', 'value' => 'Discord: ana#1234'],
        ],
        'is_active' => true,
    ], $profile));

    return [$user, $record];
}

test('the recruiter role has its own badge and cannot be chosen at sign-up', function () {
    expect(UserRole::Recruiter->badgeIcon())->toBe('identification')
        ->and(UserRole::Recruiter->badgeColor())->toBe('emerald')
        ->and(UserRole::registrable())->not->toContain(UserRole::Recruiter)
        ->and(UserRole::cases())->toContain(UserRole::Recruiter);
});

test('every role has a badge', function () {
    foreach (UserRole::cases() as $role) {
        expect($role->badgeLabel())->not->toBeEmpty()
            ->and($role->badgeColor())->not->toBeEmpty()
            ->and($role->badgeIcon())->not->toBeEmpty();
    }
});

test('an administrator can give the recruiter role', function () {
    $admin = User::factory()->create(['role' => UserRole::Admin]);
    $person = User::factory()->create();

    Livewire::actingAs($admin)->test('pages::admin.users')
        ->call('changeRole', $person->id, UserRole::Recruiter->value);

    expect($person->fresh()->role)->toBe(UserRole::Recruiter)
        ->and($person->fresh()->isRecruiter())->toBeTrue();
});

test('contact channels build links only for safe formats', function () {
    expect(RecruiterContactChannel::Telegram->href('@anarecruit'))->toBe('https://t.me/anarecruit')
        ->and(RecruiterContactChannel::Telegram->href('https://t.me/ana_recruit'))->toBe('https://t.me/ana_recruit')
        ->and(RecruiterContactChannel::Email->href('ana@example.com'))->toBe('mailto:ana@example.com')
        ->and(RecruiterContactChannel::Email->href('javascript:alert(1)'))->toBeNull()
        ->and(RecruiterContactChannel::WhatsApp->href('+40 721 000 000'))->toBe('https://wa.me/40721000000')
        ->and(RecruiterContactChannel::LinkedIn->href('https://www.linkedin.com/in/ana'))->toBe('https://www.linkedin.com/in/ana')
        ->and(RecruiterContactChannel::LinkedIn->href('javascript:alert(1)'))->toBeNull()
        ->and(RecruiterContactChannel::Website->href('http://insecure.example'))->toBeNull()
        ->and(RecruiterContactChannel::Other->href('Discord: ana'))->toBeNull();
});

test('contact values are validated per channel', function () {
    $rules = fn (RecruiterContactChannel $channel) => ['value' => $channel->valueRules()];

    expect(Validator::make(['value' => 'nu-e-email'], $rules(RecruiterContactChannel::Email))->fails())->toBeTrue()
        ->and(Validator::make(['value' => 'javascript:alert(1)'], $rules(RecruiterContactChannel::Website))->fails())->toBeTrue()
        ->and(Validator::make(['value' => '@ana_recruit'], $rules(RecruiterContactChannel::Telegram))->passes())->toBeTrue()
        ->and(Validator::make(['value' => 'ab!'], $rules(RecruiterContactChannel::Telegram))->fails())->toBeTrue();
});

test('only recruiters can open the recruiter area', function () {
    $person = User::factory()->create();

    $this->actingAs($person)->get(route('recruiter.profile'))->assertForbidden();
    $this->actingAs($person)->get(route('recruiter.messages'))->assertForbidden();
});

test('a recruiter edits the page and its contacts', function () {
    [$user] = recruiterWithPage();

    Livewire::actingAs($user)->test('pages::recruiter.profile')
        ->set('headline', 'Recrutor senior')
        ->set('contacts.0.value', '@ana_new')
        ->call('save')
        ->assertHasNoErrors();

    $profile = RecruiterProfile::where('user_id', $user->id)->sole();
    expect($profile->headline)->toBe('Recrutor senior')
        ->and($profile->contacts[0])->toEqual(['channel' => 'telegram', 'value' => '@ana_new']);
});

test('invalid contact values and duplicate slugs are rejected', function () {
    [$user] = recruiterWithPage();
    recruiterWithPage(['slug' => 'other-recruiter']);

    Livewire::actingAs($user)->test('pages::recruiter.profile')
        ->set('contacts.1.value', 'nu-e-email')
        ->call('save')
        ->assertHasErrors(['contacts.1.value']);

    Livewire::actingAs($user)->test('pages::recruiter.profile')
        ->set('slug', 'other-recruiter')
        ->call('save')
        ->assertHasErrors(['slug']);
});

test('a recruiter page shows the badge and the contacts', function () {
    recruiterWithPage();

    $this->get('/ro/recruiters/ana-popescu')
        ->assertOk()
        ->assertSee('Ana Popescu')
        ->assertSee('data-role="recruiter"', false)
        ->assertSee('https://t.me/anarecruit', false)
        ->assertSee('mailto:ana@example.com', false)
        ->assertSee('Discord: ana#1234')
        ->assertDontSee('javascript:', false);
});

test('an inactive or missing recruiter page is not found', function () {
    recruiterWithPage(['is_active' => false]);

    $this->get('/ro/recruiters/ana-popescu')->assertNotFound();
    $this->get('/ro/recruiters/nu-exista')->assertNotFound();
});

test('a user who is no longer a recruiter loses the public page', function () {
    [$user] = recruiterWithPage();
    $user->role = UserRole::Person;
    $user->save();

    $this->get('/ro/recruiters/ana-popescu')->assertNotFound();
});

test('a message is stored in the inbox and the recruiter is notified', function () {
    Notification::fake();
    [$user] = recruiterWithPage();

    $this->post('/ro/recruiters/ana-popescu/message', [
        'name' => 'Ion Ionescu',
        'email' => 'ion@example.com',
        'body' => 'Caut un job de dezvoltator PHP.',
    ])->assertRedirect()->assertSessionHas('recruiter-message-sent');

    $message = RecruiterMessage::sole();
    expect($message->recruiter_id)->toBe($user->id)
        ->and($message->sender_email)->toBe('ion@example.com')
        ->and($message->read_at)->toBeNull();

    Notification::assertSentTo($user, RecruiterMessageReceived::class);
});

test('the honeypot field drops the message without a trace', function () {
    Notification::fake();
    recruiterWithPage();

    $this->post('/ro/recruiters/ana-popescu/message', [
        'name' => 'Robot',
        'email' => 'robot@example.com',
        'body' => 'Mesaj suficient de lung pentru validare.',
        'website' => 'http://spam.example',
    ])->assertRedirect();

    expect(RecruiterMessage::count())->toBe(0);
    Notification::assertNothingSent();
});

test('invalid messages return the errors to the message form', function () {
    recruiterWithPage();

    $this->post('/ro/recruiters/ana-popescu/message', [
        'name' => '',
        'email' => 'nu-e-email',
        'body' => 'scurt',
    ])->assertSessionHasErrorsIn('recruiter-message', ['name', 'email', 'body']);

    expect(RecruiterMessage::count())->toBe(0);
});

test('a recruiter sees only their own messages and can mark them as read', function () {
    [$ana] = recruiterWithPage();
    [$other] = recruiterWithPage(['slug' => 'other-recruiter']);

    $mine = RecruiterMessage::create([
        'recruiter_id' => $ana->id, 'sender_name' => 'Ion Ionescu', 'sender_email' => 'ion@example.com', 'body' => 'Mesajul meu.',
    ]);
    $theirs = RecruiterMessage::create([
        'recruiter_id' => $other->id, 'sender_name' => 'Maria Pop', 'sender_email' => 'maria@example.com', 'body' => 'Alt mesaj.',
    ]);

    Livewire::actingAs($ana)->test('pages::recruiter.messages')
        ->assertSee('Ion Ionescu')
        ->assertDontSee('Maria Pop')
        ->call('markRead', $theirs->id)
        ->call('markRead', $mine->id);

    expect($theirs->fresh()->read_at)->toBeNull()
        ->and($mine->fresh()->read_at)->not->toBeNull();
});

test('the recruiter dashboard links to the inbox and the page', function () {
    [$user] = recruiterWithPage();

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertSee('data-test="dashboard-recruiter"', false);
});

test('the public CV page shows the owner badge next to the name', function () {
    $user = User::factory()->create();
    $resume = Resume::factory()->published()->for($user)->create(['title' => 'CV test']);

    $this->get(route('resumes.public', ['locale' => $resume->default_locale, 'slug' => $resume->slug]))
        ->assertOk()
        ->assertSee('data-test="public-owner"', false)
        ->assertSee('data-role="person"', false);
});
