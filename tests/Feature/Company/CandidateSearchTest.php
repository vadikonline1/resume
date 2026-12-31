<?php

use App\Enums\ResumeSectionType;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Resume;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    Notification::fake();
    $this->owner = User::factory()->company()->create();
    $this->company = Company::factory()->withOwner($this->owner)->verified()->create();
});

/**
 * @param  array<string, mixed>  $attributes
 * @param  array<string, mixed>  $personal
 */
function findableResume(string $name, string $headline, array $attributes = [], array $personal = [], string $mode = 'public'): Resume
{
    $resume = Resume::factory()->published($mode)->initialized()->create([
        'user_id' => User::factory()->create(['name' => $name])->id,
        'visible_to_companies' => true,
        ...$attributes,
    ]);
    $resume->personal->update(['headline' => ['ro' => $headline], 'city' => 'Chișinău', 'country' => 'Moldova', ...$personal]);

    return $resume;
}

test('a company finds only published CVs whose owners agreed', function () {
    findableResume('Ana Vizibila', 'Contabilă');
    findableResume('Dan Doarlink', 'Contabil', mode: 'link_only');
    findableResume('Ion Refuza', 'Contabil', ['visible_to_companies' => false]);
    findableResume('Eva Privata', 'Contabilă', mode: 'private');
    findableResume('Leo Suspendat', 'Contabil')->user->forceFill(['suspended_at' => now()])->save();
    findableResume('Mia Stearsa', 'Contabilă')->user->delete();

    Livewire::actingAs($this->owner)
        ->test('pages::company.candidates')
        ->assertSee('Ana Vizibila')
        ->assertSee('Dan Doarlink')
        ->assertDontSee('Ion Refuza')
        ->assertDontSee('Eva Privata')
        ->assertDontSee('Leo Suspendat')
        ->assertDontSee('Mia Stearsa');
});

test('the search ignores case and Romanian diacritics and looks in visible sections', function () {
    $ana = findableResume('Ana Popescu', 'Vânzătoare', ['category' => 'sales'], ['work_modes' => ['remote']]);
    findableResume('Dan Rusu', 'Șofer', [], ['city' => 'Bălți']);

    $section = $ana->sections()->where('type', ResumeSectionType::DigitalSkills->value)->first() ?? $ana->addSection(ResumeSectionType::DigitalSkills);
    $section->items()->create(['title' => ['ro' => 'Navision'], 'position' => 1]);

    $page = Livewire::actingAs($this->owner)->test('pages::company.candidates');

    foreach ([['q', 'vanzatoare'], ['q', 'NAVISION'], ['category', 'sales'], ['mode', 'remote'], ['city', 'chisinau']] as [$field, $value]) {
        $page->set(['q' => '', 'city' => '', 'category' => '', 'mode' => ''])->set($field, $value)
            ->assertSee('Ana Popescu')->assertDontSee('Dan Rusu');
    }

    $section->update(['is_visible' => false]);
    $page->set(['q' => '', 'city' => '', 'category' => '', 'mode' => ''])->set('q', 'navision')->assertDontSee('Ana Popescu');
});

test('the card respects the privacy settings', function () {
    $resume = findableResume('Ana Popescu', 'Contabilă', [], ['phone' => '+373 600 222']);
    $resume->update(['privacy' => array_merge($resume->privacySettings(), ['show_last_name' => false])]);

    Livewire::actingAs($this->owner)
        ->test('pages::company.candidates')
        ->assertSee('Ana P.')
        ->assertDontSee('Popescu')
        ->assertDontSee('+373 600 222')
        ->assertDontSee($resume->user->email);
});

test('an unverified company sees why it cannot search and cannot contact anyone', function () {
    $resume = findableResume('Ana Popescu', 'Contabilă');
    $this->company->forceFill(['verified_at' => null])->save();

    Livewire::actingAs($this->owner->fresh())
        ->test('pages::company.candidates')
        ->assertSee('data-test="candidates-unverified"', false)
        ->assertDontSee('Ana Popescu')
        ->call('openContact', $resume->id)
        ->assertForbidden();
});

test('candidates and guests cannot open the search', function () {
    $this->get(route('company.candidates'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route('company.candidates'))->assertForbidden();
});

test('a company writes to a found candidate and disappears for the one who blocked it', function () {
    $resume = findableResume('Ana Popescu', 'Contabilă');

    Livewire::actingAs($this->owner)
        ->test('pages::company.candidates')
        ->call('openContact', $resume->id)
        ->set('contactBody', 'Avem un post pentru tine.')
        ->call('sendMessage')
        ->assertHasNoErrors();

    $conversation = Conversation::query()->firstOrFail();
    expect($conversation->user_id)->toBe($resume->user_id);

    $conversation->update(['blocked_at' => now()]);
    Livewire::actingAs($this->owner)->test('pages::company.candidates')->assertDontSee('Ana Popescu');
});

test('the consent is off by default, is saved on the privacy page and is not copied to a duplicate', function () {
    $user = User::factory()->create();
    $resume = Resume::factory()->published('public')->initialized()->create(['user_id' => $user->id]);
    expect($resume->fresh()->visible_to_companies)->toBeFalse();

    Livewire::actingAs($user)
        ->test('pages::resumes.privacy', ['resume' => $resume])
        ->set('visible_to_companies', true)
        ->call('save')
        ->assertHasNoErrors();

    expect($resume->fresh()->visible_to_companies)->toBeTrue()
        ->and($resume->fresh()->duplicate('Copie')->fresh()->visible_to_companies)->toBeFalse();
});
