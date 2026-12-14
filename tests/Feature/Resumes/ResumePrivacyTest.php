<?php

use App\Models\Resume;
use App\Models\User;
use Livewire\Livewire;

function privacyResume(): Resume
{
    $resume = Resume::factory()->initialized()->create();
    $resume->personal->update(['email' => 'hidden@example.com', 'phone' => '+373 60 000 111']);

    return $resume->fresh();
}

test('new CVs are private with every personal field hidden', function () {
    $resume = privacyResume();

    expect($resume->mode())->toBe('private')
        ->and($resume->is_published)->toBeFalse()
        ->and($resume->privacySettings())->toEqual(Resume::defaultPrivacy());
});

test('the owner opens the privacy page', function () {
    $resume = privacyResume();

    $this->actingAs($resume->user)
        ->get(route('resumes.privacy', $resume))
        ->assertOk()
        ->assertSee('Privacy and publishing')
        ->assertSee('data-test="visitor-preview"', false);
});

test('other users cannot open or change the privacy settings', function () {
    $resume = privacyResume();
    $other = User::factory()->create();

    $this->get(route('resumes.privacy', $resume))->assertRedirect(route('login'));

    $this->actingAs($other)->get(route('resumes.privacy', $resume))->assertForbidden();

    $admin = User::factory()->admin()->create();
    $this->actingAs($admin)->get(route('resumes.privacy', $resume))->assertForbidden();
});

test('the owner publishes the CV and chooses what visitors see', function () {
    $resume = privacyResume();

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.privacy', ['resume' => $resume])
        ->set('mode', 'public')
        ->set('show_phone', true)
        ->set('show_last_name', false)
        ->set('hide_in_search', false)
        ->call('save')
        ->assertHasNoErrors();

    auth()->logout();
    $resume->refresh();
    expect($resume->privacySettings())->toMatchArray([
        'mode' => 'public',
        'show_email' => false,
        'show_phone' => true,
        'show_last_name' => false,
        'hide_in_search' => false,
    ])
        ->and($resume->is_published)->toBeTrue()
        ->and($resume->published_at)->not->toBeNull()
        ->and($resume->isIndexable())->toBeTrue();

    $this->get("/ro/cv/{$resume->slug}")->assertOk()->assertSee('+373 60 000 111')->assertDontSee('hidden@example.com');
});

test('making the CV private again hides it from visitors', function () {
    $resume = Resume::factory()->initialized()->published('link_only')->create();
    $this->get("/ro/cv/{$resume->slug}")->assertOk();

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.privacy', ['resume' => $resume])
        ->set('mode', 'private')
        ->call('save');

    expect($resume->fresh()->is_published)->toBeFalse();
    auth()->logout();
    $this->get("/ro/cv/{$resume->slug}")->assertNotFound();
});

test('invalid modes are rejected', function () {
    $resume = privacyResume();

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.privacy', ['resume' => $resume])
        ->set('mode', 'everyone')
        ->call('save')
        ->assertHasErrors('mode');

    expect($resume->fresh()->mode())->toBe('private');
});

test('the visitor preview follows the unsaved settings', function () {
    $resume = privacyResume();

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.privacy', ['resume' => $resume])
        ->assertDontSee('hidden@example.com')
        ->set('show_email', true)
        ->assertSee('hidden@example.com')
        ->assertSee('data-test="privacy-unsaved"', false);

    expect($resume->fresh()->shows('show_email'))->toBeFalse();
});

test('the public links are listed for every CV language once published', function () {
    $resume = Resume::factory()->initialized()->published('public')->create(['enabled_locales' => ['ro', 'en']]);

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.privacy', ['resume' => $resume])
        ->assertSee(url("/ro/cv/{$resume->slug}"))
        ->assertSee(url("/en/cv/{$resume->slug}"))
        ->assertDontSee(url("/ru/cv/{$resume->slug}"));
});

test('a duplicated CV starts private', function () {
    $resume = Resume::factory()->initialized()->published('public', ['show_phone' => true])->create();

    $copy = $resume->duplicate('Copie');

    expect($copy->mode())->toBe('private')
        ->and($copy->is_published)->toBeFalse()
        ->and($copy->shows('show_phone'))->toBeTrue();
});

test('the CV list and the editor show the publishing status', function () {
    $resume = Resume::factory()->initialized()->published('link_only')->create();

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.index')
        ->assertSee('data-mode="link_only"', false);

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.edit', ['resume' => $resume])
        ->assertSee('data-mode="link_only"', false)
        ->assertSee(route('resumes.privacy', $resume));
});
