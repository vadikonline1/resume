<?php

use App\Enums\ResumeSectionType;
use App\Models\Resume;
use App\Models\User;
use Livewire\Livewire;

test('candidates see their CV list', function () {
    $user = User::factory()->create();
    Resume::factory()->for($user)->create(['title' => 'CV Backend']);
    Resume::factory()->create(['title' => 'Someone else']);

    $this->actingAs($user)
        ->get(route('resumes.index'))
        ->assertOk()
        ->assertSee('CV Backend')
        ->assertDontSee('Someone else');
});

test('company and guest accounts cannot open the CV pages', function () {
    $this->get(route('resumes.index'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->company()->create())
        ->get(route('resumes.index'))
        ->assertForbidden();
});

test('a candidate creates a CV with the default sections and personal header', function () {
    $user = User::factory()->create(['name' => 'Ion Popescu']);

    Livewire::actingAs($user)
        ->test('pages::resumes.index')
        ->set('title', 'CV Developer')
        ->set('locale', 'en')
        ->call('create')
        ->assertHasNoErrors()
        ->assertRedirect();

    $resume = $user->resumes()->firstOrFail();

    expect($resume->title)->toBe('CV Developer')
        ->and($resume->default_locale)->toBe('en')
        ->and($resume->enabled_locales)->toBe(['en'])
        ->and($resume->is_published)->toBeFalse()
        ->and($resume->privacy['mode'])->toBe('private')
        ->and($resume->privacy['show_email'])->toBeFalse()
        ->and($resume->slug)->toMatch(Resume::SLUG_PATTERN)->toStartWith('ion-popescu-')
        ->and($resume->personal->first_name)->toBe('Ion')
        ->and($resume->personal->last_name)->toBe('Popescu')
        ->and($resume->personal->email)->toBe($user->email)
        ->and($resume->sections->pluck('type')->all())->toBe(ResumeSectionType::defaults());
});

test('creating a CV validates the name and language', function () {
    Livewire::actingAs(User::factory()->create())
        ->test('pages::resumes.index')
        ->set('title', '')
        ->set('locale', 'de')
        ->call('create')
        ->assertHasErrors(['title' => 'required', 'locale']);
});

test('slugs are unique, including deleted CVs', function () {
    $slugs = collect(range(1, 20))->map(fn () => Resume::uniqueSlug('Ana Maria'));

    expect($slugs->unique())->toHaveCount(20);

    $deleted = Resume::factory()->create();
    $deleted->delete();

    expect(Resume::withTrashed()->where('slug', $deleted->slug)->count())->toBe(1);
});

test('the number of CVs per candidate is limited', function () {
    config(['resumes.max_per_user' => 2]);
    $user = User::factory()->create();
    Resume::factory()->count(2)->for($user)->create();

    Livewire::actingAs($user)
        ->test('pages::resumes.index')
        ->assertSee(__('You reached the limit of :count CVs. Delete one to create another.', ['count' => 2]))
        ->set('title', 'Third')
        ->call('create')
        ->assertForbidden();

    expect($user->resumes()->count())->toBe(2);
});

test('a candidate duplicates a CV with all its content', function () {
    $user = User::factory()->create();
    $resume = Resume::factory()->for($user)->initialized()->create(['title' => 'Original']);
    $resume->sections()->first()->items()->create(['title' => ['ro' => 'Despre'], 'description' => ['ro' => 'Text']]);

    Livewire::actingAs($user)
        ->test('pages::resumes.index')
        ->call('duplicate', $resume->id)
        ->assertHasNoErrors();

    $copy = $user->resumes()->whereKeyNot($resume->id)->firstOrFail();

    expect($copy->slug)->not->toBe($resume->slug)
        ->and($copy->title)->toContain('Original')
        ->and($copy->sections)->toHaveCount($resume->sections->count())
        ->and($copy->sections->first()->items->first()->getTranslation('description', 'ro'))->toBe('Text')
        ->and($copy->personal->email)->toBe($resume->personal->email);
});

test('a candidate deletes a CV (soft delete)', function () {
    $user = User::factory()->create();
    $resume = Resume::factory()->for($user)->create();

    Livewire::actingAs($user)
        ->test('pages::resumes.index')
        ->call('delete', $resume->id);

    expect($resume->fresh()->trashed())->toBeTrue();
    $this->actingAs($user)->get(route('resumes.edit', $resume))->assertNotFound();
});

test('nobody can duplicate or delete someone else\'s CV', function () {
    $resume = Resume::factory()->create();

    Livewire::actingAs(User::factory()->create())
        ->test('pages::resumes.index')
        ->call('delete', $resume->id)
        ->assertNotFound();

    Livewire::actingAs(User::factory()->create())
        ->test('pages::resumes.index')
        ->call('duplicate', $resume->id)
        ->assertNotFound();

    expect($resume->fresh()->trashed())->toBeFalse()
        ->and(Resume::count())->toBe(1);
});

test('the sidebar shows My CVs only for candidates', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('dashboard'))
        ->assertSee('data-test="nav-resumes"', false);

    $this->actingAs(User::factory()->company()->create())
        ->get(route('dashboard'))
        ->assertDontSee('data-test="nav-resumes"', false);
});
