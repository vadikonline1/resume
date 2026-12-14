<?php

use App\Enums\ResumeSectionType;
use App\Models\Resume;
use App\Models\ResumeItem;
use App\Models\ResumeSection;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function editorFor(Resume $resume): Testable
{
    return Livewire::actingAs($resume->user)->test('pages::resumes.edit', ['resume' => $resume]);
}

function sectionOf(Resume $resume, ResumeSectionType $type): ResumeSection
{
    return $resume->sections()->where('type', $type->value)->firstOrFail();
}

test('the owner opens the editor with the preview', function () {
    $resume = Resume::factory()->initialized()->create(['title' => 'CV QA']);

    $this->actingAs($resume->user)
        ->get(route('resumes.edit', $resume))
        ->assertOk()
        ->assertSee('CV QA')
        ->assertSee('data-test="resume-preview"', false)
        ->assertSee($resume->slug);
});

test('nobody else can open or change the editor', function () {
    $resume = Resume::factory()->initialized()->create();
    $other = User::factory()->create();

    $this->actingAs($other)->get(route('resumes.edit', $resume))->assertForbidden();
    $this->actingAs(User::factory()->admin()->create())->get(route('resumes.edit', $resume))->assertForbidden();
});

test('personal details are saved, with sensitive fields encrypted in the database', function () {
    $resume = Resume::factory()->initialized()->create();

    editorFor($resume)
        ->set('personal.first_name', 'Maria')
        ->set('personal.last_name', 'Ionescu')
        ->set('personal.headline', 'Contabilă')
        ->set('personal.email', 'maria@example.com')
        ->set('personal.phone', '+373 69 111 222')
        ->set('personal.address', 'str. Ștefan cel Mare 1')
        ->set('personal.birth_date', '1990-05-01')
        ->call('addLink')
        ->set('personal.links.0.label', 'LinkedIn')
        ->set('personal.links.0.url', 'https://linkedin.com/in/maria')
        ->call('savePersonal')
        ->assertHasNoErrors()
        ->assertSee('Maria Ionescu');

    $personal = $resume->personal()->firstOrFail();
    expect($personal->email)->toBe('maria@example.com')
        ->and($personal->getTranslation('headline', 'ro'))->toBe('Contabilă')
        ->and($personal->links)->toEqual([['network' => 'linkedin', 'label' => 'LinkedIn', 'url' => 'https://linkedin.com/in/maria']]);

    $raw = DB::table('resume_personal')->where('id', $personal->id)->first();
    foreach (['email', 'phone', 'address', 'birth_date'] as $column) {
        expect($raw->{$column})->not->toContain('maria')->not->toContain('111')->not->toContain('Ștefan')->not->toContain('1990');
    }
});

test('personal details are validated', function () {
    $resume = Resume::factory()->initialized()->create();

    editorFor($resume)
        ->set('personal.first_name', '')
        ->set('personal.email', 'not-an-email')
        ->set('personal.phone', 'call me')
        ->set('personal.birth_date', '2999-01-01')
        ->call('addLink')
        ->set('personal.links.0.url', 'javascript:alert(1)')
        ->call('savePersonal')
        ->assertHasErrors(['personal.first_name', 'personal.email', 'personal.phone', 'personal.birth_date', 'personal.links.0.url']);
});

test('entries are added, edited and deleted', function () {
    $resume = Resume::factory()->initialized()->create();
    $section = sectionOf($resume, ResumeSectionType::Experience);

    editorFor($resume)
        ->call('newItem', $section->id)
        ->set('item.title', 'Contabil')
        ->set('item.subtitle', 'Firma SRL')
        ->set('item.location', 'Chișinău')
        ->set('item.start_date', '2020-01')
        ->set('item.is_current', true)
        ->set('item.description', 'Rapoarte lunare')
        ->call('saveItem')
        ->assertHasNoErrors()
        ->assertSee('Contabil');

    $item = $section->items()->firstOrFail();
    expect($item->getTranslation('title', 'ro'))->toBe('Contabil')
        ->and($item->start_date->format('Y-m-d'))->toBe('2020-01-01')
        ->and($item->is_current)->toBeTrue()
        ->and($item->end_date)->toBeNull();

    editorFor($resume)
        ->call('editItem', $item->id)
        ->assertSet('item.title', 'Contabil')
        ->set('item.title', 'Contabil-șef')
        ->set('item.is_current', false)
        ->set('item.end_date', '2023-12')
        ->call('saveItem')
        ->assertHasNoErrors();

    expect($item->fresh()->getTranslation('title', 'ro'))->toBe('Contabil-șef')
        ->and($item->fresh()->end_date->format('Y-m'))->toBe('2023-12');

    editorFor($resume)->call('deleteItem', $item->id);
    expect(ResumeItem::find($item->id))->toBeNull();
});

test('entries are validated by section type', function () {
    $resume = Resume::factory()->initialized()->create();

    editorFor($resume)
        ->call('newItem', sectionOf($resume, ResumeSectionType::Experience)->id)
        ->set('item.title', '')
        ->set('item.start_date', '2022-05')
        ->set('item.end_date', '2021-01')
        ->call('saveItem')
        ->assertHasErrors(['item.title' => 'required', 'item.end_date']);

    editorFor($resume)
        ->call('newItem', sectionOf($resume, ResumeSectionType::Summary)->id)
        ->set('item.description', '')
        ->call('saveItem')
        ->assertHasErrors(['item.description' => 'required']);

    editorFor($resume)
        ->call('newItem', sectionOf($resume, ResumeSectionType::Languages)->id)
        ->set('item.title', 'Engleză')
        ->set('item.cefr.reading', 'Z9')
        ->call('saveItem')
        ->assertHasErrors(['item.cefr.reading']);
});

test('language entries store CEFR levels or mother tongue', function () {
    $resume = Resume::factory()->initialized()->create();
    $section = sectionOf($resume, ResumeSectionType::Languages);

    editorFor($resume)
        ->call('newItem', $section->id)
        ->set('item.title', 'Engleză')
        ->set('item.cefr.listening', 'C1')
        ->set('item.cefr.writing', 'B2')
        ->call('saveItem')
        ->assertHasNoErrors()
        ->call('newItem', $section->id)
        ->set('item.title', 'Română')
        ->set('item.native', true)
        ->call('saveItem')
        ->assertHasNoErrors()
        ->assertSee(__('Mother tongue'));

    [$english, $romanian] = $section->items()->get()->all();
    // MySQL reordonează cheile JSON, deci comparăm fără ordinea cheilor.
    expect($english->meta)->toEqual(['cefr' => ['listening' => 'C1', 'writing' => 'B2']])
        ->and($romanian->meta)->toEqual(['native' => true]);
});

test('the summary section keeps a single entry', function () {
    $resume = Resume::factory()->initialized()->create();
    $section = sectionOf($resume, ResumeSectionType::Summary);

    editorFor($resume)
        ->call('newItem', $section->id)
        ->set('item.description', 'Prima variantă')
        ->call('saveItem')
        ->call('newItem', $section->id)
        ->assertSet('item.description', 'Prima variantă')
        ->set('item.description', 'A doua variantă')
        ->call('saveItem');

    expect($section->items()->count())->toBe(1)
        ->and($section->items()->first()->getTranslation('description', 'ro'))->toBe('A doua variantă');
});

test('sections are added, renamed, hidden and deleted', function () {
    $resume = Resume::factory()->initialized()->create();

    editorFor($resume)
        ->set('newSectionType', 'projects')
        ->call('addSection')
        ->assertHasNoErrors()
        ->set('newSectionType', 'experience')
        ->call('addSection')
        ->assertHasErrors(['newSectionType'])
        ->set('newSectionType', 'custom')
        ->set('newSectionTitle', '')
        ->call('addSection')
        ->assertHasErrors(['newSectionTitle'])
        ->set('newSectionTitle', 'Publicații')
        ->call('addSection')
        ->assertHasNoErrors()
        ->assertSee('Publicații');

    expect($resume->sections()->pluck('type')->map->value->all())->toContain('projects', 'custom');

    $projects = sectionOf($resume, ResumeSectionType::Projects);

    editorFor($resume)
        ->call('startRename', $projects->id)
        ->set('sectionTitle', 'Proiecte open-source')
        ->call('renameSection')
        ->call('toggleSection', $projects->id);

    $projects->refresh();
    expect($projects->displayTitle('ro'))->toBe('Proiecte open-source')
        ->and($projects->is_visible)->toBeFalse();

    editorFor($resume)->call('deleteSection', $projects->id);
    expect(ResumeSection::find($projects->id))->toBeNull();
});

test('sections and entries are reordered', function () {
    $resume = Resume::factory()->initialized()->create();
    $ids = $resume->sections()->pluck('id')->all();

    editorFor($resume)->call('sortSections', $ids[3], 0);

    expect($resume->sections()->pluck('id')->all())
        ->toBe([$ids[3], $ids[0], $ids[1], $ids[2], ...array_slice($ids, 4)]);

    $section = sectionOf($resume, ResumeSectionType::Experience);
    $a = $section->items()->create(['title' => ['ro' => 'A'], 'position' => 0]);
    $b = $section->items()->create(['title' => ['ro' => 'B'], 'position' => 1]);
    $c = $section->items()->create(['title' => ['ro' => 'C'], 'position' => 2]);

    editorFor($resume)->call('sortItems', $c->id, 0);

    expect($section->items()->pluck('id')->all())->toBe([$c->id, $a->id, $b->id]);
});

test('sections and entries of another CV cannot be changed', function () {
    $resume = Resume::factory()->initialized()->create();
    $foreign = Resume::factory()->initialized()->create();
    $foreignSection = $foreign->sections()->firstOrFail();
    $foreignItem = $foreignSection->items()->create(['title' => ['ro' => 'Străin']]);

    editorFor($resume)->call('deleteSection', $foreignSection->id)->assertNotFound();
    editorFor($resume)->call('editItem', $foreignItem->id)->assertNotFound();
    editorFor($resume)->call('deleteItem', $foreignItem->id)->assertNotFound();
    editorFor($resume)->call('sortItems', $foreignItem->id, 0)->assertNotFound();
    editorFor($resume)->call('newItem', $foreignSection->id)->assertNotFound();

    expect(ResumeSection::find($foreignSection->id))->not->toBeNull()
        ->and(ResumeItem::find($foreignItem->id))->not->toBeNull();
});

test('the resume id cannot be swapped from the browser', function () {
    $resume = Resume::factory()->initialized()->create();
    $foreign = Resume::factory()->initialized()->create();

    expect(fn () => editorFor($resume)->set('resumeId', $foreign->id))
        ->toThrow(CannotUpdateLockedPropertyException::class);
});

test('settings change the name, slug and languages', function () {
    $resume = Resume::factory()->initialized()->create();
    $taken = Resume::factory()->create();

    editorFor($resume)
        ->set('slug', 'Bad Slug!')
        ->call('saveSettings')
        ->assertHasErrors(['slug'])
        ->set('slug', $taken->slug)
        ->call('saveSettings')
        ->assertHasErrors(['slug' => 'unique'])
        ->set('title', 'CV nou')
        ->set('slug', 'maria-ionescu')
        ->set('defaultLocale', 'ro')
        ->set('enabledLocales', ['en', 'ru'])
        ->call('saveSettings')
        ->assertHasNoErrors();

    $resume->refresh();
    expect($resume->title)->toBe('CV nou')
        ->and($resume->slug)->toBe('maria-ionescu')
        ->and($resume->enabled_locales)->toBe(['ro', 'ru', 'en']);
});

test('content is edited per language without touching the other languages', function () {
    $resume = Resume::factory()->initialized()->create(['enabled_locales' => ['ro', 'en']]);
    $section = sectionOf($resume, ResumeSectionType::Experience);
    $item = $section->items()->create(['title' => ['ro' => 'Programator']]);

    editorFor($resume)
        ->set('editLocale', 'en')
        ->assertSee(__('Not translated'))
        ->call('editItem', $item->id)
        ->assertSet('item.title', '')
        ->set('item.title', 'Programmer')
        ->call('saveItem')
        ->assertHasNoErrors()
        ->set('personal.headline', 'Developer')
        ->call('savePersonal');

    $item->refresh();
    expect($item->getTranslation('title', 'ro'))->toBe('Programator')
        ->and($item->getTranslation('title', 'en'))->toBe('Programmer')
        ->and($resume->personal()->first()->getTranslation('headline', 'en'))->toBe('Developer');

    // O limbă neactivată nu poate fi editată.
    editorFor($resume)->set('editLocale', 'ru')->assertSet('editLocale', 'ro');
});

test('the preview falls back to the main language for untranslated text', function () {
    $resume = Resume::factory()->initialized()->create(['enabled_locales' => ['ro', 'en']]);
    sectionOf($resume, ResumeSectionType::Experience)->items()->create(['title' => ['ro' => 'Programator']]);

    editorFor($resume)
        ->set('editLocale', 'en')
        ->assertSeeHtml('lang="en"')
        ->assertSee('Programator');
});
