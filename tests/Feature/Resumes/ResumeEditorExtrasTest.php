<?php

use App\Enums\ResumeSectionType;
use App\Models\Resume;
use App\Models\ResumeItem;
use App\Models\ResumeSection;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function extrasEditor(Resume $resume): Testable
{
    return Livewire::actingAs($resume->user)->test('pages::resumes.edit', ['resume' => $resume]);
}

function extrasSection(Resume $resume, ResumeSectionType $type): ResumeSection
{
    return $resume->sections()->where('type', $type->value)->firstOrFail();
}

test('descriptions keep safe formatting and show lists in the preview', function () {
    $resume = Resume::factory()->initialized()->create();
    $section = extrasSection($resume, ResumeSectionType::Experience);

    extrasEditor($resume)
        ->call('newItem', $section->id)
        ->set('item.title', 'Programator')
        ->set('item.description', '<div>Sarcini:</div><ul><li>API <strong>REST</strong></li><li>Teste</li></ul><script>alert(1)</script>')
        ->call('saveItem')
        ->assertHasNoErrors()
        ->assertSeeHtml('<ul><li>API <strong>REST</strong></li><li>Teste</li></ul>')
        ->assertDontSeeHtml('<script>alert(1)</script>');

    expect($section->items()->first()->getTranslation('description', 'ro'))
        ->toBe('<div>Sarcini:</div><ul><li>API <strong>REST</strong></li><li>Teste</li></ul>');
});

test('the description length is counted on the visible text', function () {
    $resume = Resume::factory()->initialized()->create();

    extrasEditor($resume)
        ->call('newItem', extrasSection($resume, ResumeSectionType::Experience)->id)
        ->set('item.title', 'X')
        ->set('item.description', '<div>'.str_repeat('a', 3001).'</div>')
        ->call('saveItem')
        ->assertHasErrors(['item.description']);

    extrasEditor($resume)
        ->call('newItem', extrasSection($resume, ResumeSectionType::Summary)->id)
        ->set('item.description', '<div><br></div>')
        ->call('saveItem')
        ->assertHasErrors(['item.description']);
});

test('a new position joins its organization, also in the other languages', function () {
    $resume = Resume::factory()->initialized()->create(['enabled_locales' => ['ro', 'en']]);
    $section = extrasSection($resume, ResumeSectionType::Experience);
    $first = $section->items()->create(['title' => ['ro' => 'Junior'], 'subtitle' => ['ro' => 'Acme SRL', 'en' => 'Acme LLC'], 'location' => ['ro' => 'Chișinău'], 'position' => 0]);
    $other = $section->items()->create(['title' => ['ro' => 'Stagiar'], 'subtitle' => ['ro' => 'Beta'], 'position' => 1]);

    extrasEditor($resume)
        ->call('addPosition', $first->id)
        ->assertSet('item.subtitle', 'Acme SRL')
        ->assertSet('item.location', 'Chișinău')
        ->set('item.title', 'Senior')
        ->call('saveItem')
        ->assertHasNoErrors()
        ->assertSeeHtml('data-test="preview-group"');

    $new = $section->items()->where('id', '!=', $first->id)->where('id', '!=', $other->id)->firstOrFail();
    expect($new->getTranslation('subtitle', 'en'))->toBe('Acme LLC')
        ->and($section->items()->pluck('id')->all())->toBe([$new->id, $first->id, $other->id]);
});

test('choosing an existing organization fills in its location', function () {
    $resume = Resume::factory()->initialized()->create();
    $section = extrasSection($resume, ResumeSectionType::Education);
    $section->items()->create(['title' => ['ro' => 'Licență'], 'subtitle' => ['ro' => 'USM'], 'location' => ['ro' => 'Chișinău']]);

    extrasEditor($resume)
        ->call('newItem', $section->id)
        ->set('item.subtitle', 'usm')
        ->assertSet('item.location', 'Chișinău');
});

test('an organization is renamed for all its positions and moved as a block', function () {
    $resume = Resume::factory()->initialized()->create();
    $section = extrasSection($resume, ResumeSectionType::Experience);
    $a1 = $section->items()->create(['title' => ['ro' => 'A1'], 'subtitle' => ['ro' => 'Acme'], 'position' => 0]);
    $a2 = $section->items()->create(['title' => ['ro' => 'A2'], 'subtitle' => ['ro' => 'acme'], 'position' => 1]);
    $b = $section->items()->create(['title' => ['ro' => 'B'], 'subtitle' => ['ro' => 'Beta'], 'position' => 2]);

    extrasEditor($resume)
        ->call('editGroup', $a2->id)
        ->assertSet('groupName', 'acme')
        ->set('groupName', 'Acme Group')
        ->set('groupLocation', 'Bălți')
        ->call('saveGroup')
        ->assertHasNoErrors()
        ->call('sortGroups', $a1->id, 1)
        ->call('sortGroupItems', $a2->id, 0);

    expect($a1->fresh()->getTranslation('subtitle', 'ro'))->toBe('Acme Group')
        ->and($a2->fresh()->getTranslation('location', 'ro'))->toBe('Bălți')
        ->and($b->fresh()->getTranslation('subtitle', 'ro'))->toBe('Beta')
        ->and($section->items()->pluck('id')->all())->toBe([$b->id, $a2->id, $a1->id]);
});

test('driving licence categories are chosen with checkboxes', function () {
    $resume = Resume::factory()->initialized()->create();
    $section = $resume->sections()->create(['type' => ResumeSectionType::DrivingLicence->value, 'title' => ['ro' => 'Permis'], 'position' => 9]);

    extrasEditor($resume)
        ->call('newItem', $section->id)
        ->set('item.categories', ['B', 'A', 'Z'])
        ->call('saveItem')
        ->assertHasErrors(['item.categories.2'])
        ->set('item.categories', ['B', 'A'])
        ->call('saveItem')
        ->assertHasNoErrors()
        ->assertSeeHtml('data-test="category-B"');

    $item = $section->items()->firstOrFail();
    expect($item->meta['categories'])->toBe(['A', 'B'])
        ->and($item->getTranslation('title', 'ro'))->toBe('A, B');

    // A doua apăsare pe „Adaugă” deschide același permis.
    extrasEditor($resume)->call('newItem', $section->id)->assertSet('item.categories', ['A', 'B']);
});

test('skills are added in bulk without duplicates', function () {
    $resume = Resume::factory()->initialized()->create();
    $section = extrasSection($resume, ResumeSectionType::Skills);
    $section->items()->create(['title' => ['ro' => 'PHP']]);

    extrasEditor($resume)
        ->set("quickAdd.{$section->id}", "php, Laravel; Docker\nlaravel,  ")
        ->call('quickAddItems', $section->id)
        ->assertSet("quickAdd.{$section->id}", '')
        ->assertSee('Docker');

    expect($section->items()->get()->map(fn (ResumeItem $item) => $item->getTranslation('title', 'ro'))->all())
        ->toBe(['PHP', 'Laravel', 'Docker']);
});

test('languages show the mother tongue and a grouped CEFR table', function () {
    $resume = Resume::factory()->initialized()->create();
    $section = extrasSection($resume, ResumeSectionType::Languages);
    $section->items()->create(['title' => ['ro' => 'Română'], 'meta' => ['native' => true], 'position' => 0]);
    $section->items()->create(['title' => ['ro' => 'Rusă'], 'meta' => ['cefr' => ['listening' => 'C1', 'reading' => 'C1', 'spoken_production' => 'C1', 'spoken_interaction' => 'C1', 'writing' => 'B1']], 'position' => 1]);

    extrasEditor($resume)
        ->assertSeeHtml('data-test="mother-tongues"')
        ->assertSeeInOrder([__('Mother tongue'), 'Română', __('Understanding'), __('Speaking'), __('Writing'), __('Listening'), __('Reading'), 'Rusă', 'C1', 'B1']);
});

test('about me keeps several nationalities, work modes and relocation', function () {
    $resume = Resume::factory()->initialized()->create();

    extrasEditor($resume)
        ->set('personal.first_name', 'Ana')
        ->set('personal.last_name', 'Pop')
        ->set('personal.nationalities.0', 'moldovenească')
        ->call('addNationality')
        ->set('personal.nationalities.1', 'română')
        ->set('personal.work_modes', ['remote', 'hybrid'])
        ->set('personal.relocation', 'temporary')
        ->call('savePersonal')
        ->assertHasNoErrors()
        ->assertSee(['moldovenească, română', __('Hybrid'), __('Remote')]);

    $personal = $resume->personal()->firstOrFail();
    expect($personal->nationalities())->toBe(['moldovenească', 'română'])
        ->and($personal->work_modes)->toEqual(['hybrid', 'remote'])
        ->and($personal->relocation?->value)->toBe('temporary');

    extrasEditor($resume)
        ->set('personal.relocation', 'forever')
        ->set('personal.nationalities.0', 'a, b')
        ->call('savePersonal')
        ->assertHasErrors(['personal.relocation', 'personal.nationalities.0'])
        ->assertDispatched('personal-tab', tab: 'about');

    extrasEditor($resume)
        ->call('addLink', 'website')
        ->set('personal.links.0.url', 'nu e link')
        ->call('savePersonal')
        ->assertHasErrors(['personal.links.0.url'])
        ->assertDispatched('personal-tab', tab: 'social');
});

test('social profiles accept a user name and become links', function () {
    $resume = Resume::factory()->initialized()->create();

    extrasEditor($resume)
        ->set('personal.first_name', 'Ana')
        ->set('personal.last_name', 'Pop')
        ->call('addLink', 'github')
        ->set('personal.links.0.url', 'vadikonline1')
        ->call('addLink', 'website')
        ->set('personal.links.1.url', 'example.com')
        ->call('savePersonal')
        ->assertHasNoErrors()
        ->assertSeeHtml('href="https://github.com/vadikonline1"');

    expect($resume->personal()->firstOrFail()->links)->toEqual([
        ['network' => 'github', 'label' => '', 'url' => 'https://github.com/vadikonline1'],
        ['network' => 'website', 'label' => '', 'url' => 'https://example.com'],
    ]);
});
