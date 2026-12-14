<?php

use App\Enums\ResumeImportStatus;
use App\Enums\ResumeSectionType;
use App\Models\Resume;
use App\Models\ResumeImport;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(fn () => Storage::fake('local'));

test('the review screen shows the extracted text and the proposed sections', function () {
    $import = ResumeImport::factory()->create();

    $this->actingAs($import->user)
        ->get(route('resumes.import.show', $import))
        ->assertOk()
        ->assertSee('Extracted text')
        ->assertSee('Jane Doe')
        ->assertSee('Work experience')
        ->assertSee('Acme');
});

test('accepted sections become a new CV in the detected language', function () {
    $import = ResumeImport::factory()->create();

    Livewire::actingAs($import->user)
        ->test('pages::resumes.import-review', ['import' => $import])
        ->set('draft.sections.1.items.0.title', 'Senior developer')
        ->set('accepted.3', false) // competențele sunt respinse
        ->set('title', 'Imported from PDF')
        ->call('apply')
        ->assertHasNoErrors()
        ->assertRedirect();

    $resume = $import->user->resumes()->with('sections.items', 'personal')->sole();

    expect($resume->title)->toBe('Imported from PDF')
        ->and($resume->default_locale)->toBe('en')
        ->and($resume->enabled_locales)->toBe(['en'])
        ->and($resume->personal->first_name)->toBe('Jane')
        ->and($resume->personal->email)->toBe('jane@example.com')
        ->and($resume->sections->pluck('type')->all())->toBe([ResumeSectionType::Summary, ResumeSectionType::Experience, ResumeSectionType::Languages]);

    $job = $resume->sections[1]->items->first();
    expect($job->getTranslation('title', 'en'))->toBe('Senior developer')
        ->and($job->getTranslation('subtitle', 'en'))->toBe('Acme')
        ->and($job->start_date?->format('Y-m-d'))->toBe('2020-03-01')
        ->and($job->is_current)->toBeTrue();

    $languages = $resume->sections[2]->items;
    expect($languages[0]->meta['cefr'])->toEqual(['listening' => 'B2', 'reading' => 'B2', 'spoken_interaction' => 'B2', 'spoken_production' => 'B2', 'writing' => 'B2'])
        ->and($languages[1]->meta)->toEqual(['native' => true]);

    // După salvare nu mai rămâne nimic din draft (GDPR).
    $import->refresh();
    expect($import->status)->toBe(ResumeImportStatus::Done)
        ->and($import->resume_id)->toBe($resume->id)
        ->and($import->draft)->toBeNull()
        ->and($import->extracted_text)->toBeNull();
});

test('sections can be added to an existing CV without overwriting its data', function () {
    $user = User::factory()->create();
    $resume = Resume::factory()->for($user)->initialized()->create(['default_locale' => 'ro', 'enabled_locales' => ['ro']]);
    $resume->personal->update(['first_name' => 'Ioana', 'phone' => '']);
    $import = ResumeImport::factory()->for($user)->create();

    Livewire::actingAs($user)
        ->test('pages::resumes.import-review', ['import' => $import])
        ->set('target', 'existing')
        ->set('resumeId', $resume->id)
        ->call('apply')
        ->assertHasNoErrors();

    $resume->refresh()->load('sections.items', 'personal');

    expect($user->resumes()->count())->toBe(1)
        ->and($resume->enabled_locales)->toBe(['ro', 'en'])
        ->and($resume->personal->first_name)->toBe('Ioana') // câmpurile completate rămân
        ->and($resume->sections->where('type', ResumeSectionType::Experience))->toHaveCount(1)
        ->and($resume->sections->firstWhere('type', ResumeSectionType::Experience)->items->first()->getTranslation('title', 'en'))->toBe('Developer');
});

test('removing items and rejecting everything is validated', function () {
    $import = ResumeImport::factory()->create();

    $component = Livewire::actingAs($import->user)
        ->test('pages::resumes.import-review', ['import' => $import])
        ->call('removeItem', 3, 0)
        ->assertCount('draft.sections.3.items', 1);

    foreach (array_keys($import->draft['sections']) as $index) {
        $component->set("accepted.{$index}", false);
    }

    $component->set('includePersonal', false)
        ->call('apply')
        ->assertHasErrors('accepted');

    expect(Resume::count())->toBe(0);
});

test('the review draft is sanitised again before saving', function () {
    $import = ResumeImport::factory()->create();

    Livewire::actingAs($import->user)
        ->test('pages::resumes.import-review', ['import' => $import])
        ->set('draft.sections.1.type', 'not-a-type')
        ->set('draft.sections.0.items.0.description', '<script>alert(1)</script>Hello')
        ->call('apply')
        ->assertHasNoErrors();

    $resume = $import->user->resumes()->with('sections.items')->sole();
    expect($resume->sections->pluck('type')->all())->not->toContain(ResumeSectionType::Experience)
        ->and($resume->sections->first()->items->first()->getTranslation('description', 'en'))->toBe('alert(1)Hello');
});

test('nobody can see or apply another person\'s import, or import into another person\'s CV', function () {
    $import = ResumeImport::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($other)->get(route('resumes.import.show', $import))->assertForbidden();

    $foreign = Resume::factory()->initialized()->create();
    Livewire::actingAs($import->user)
        ->test('pages::resumes.import-review', ['import' => $import])
        ->set('target', 'existing')
        ->set('resumeId', $foreign->id)
        ->call('apply')
        ->assertHasErrors('resumeId');

    expect($foreign->sections()->count())->toBe(count(ResumeSectionType::defaults()));
});

test('the CV limit blocks creating a new CV from an import', function () {
    config(['resumes.max_per_user' => 1]);
    $user = User::factory()->create();
    Resume::factory()->for($user)->create();
    $import = ResumeImport::factory()->for($user)->create();

    Livewire::actingAs($user)
        ->test('pages::resumes.import-review', ['import' => $import])
        ->assertSet('target', 'existing')
        ->set('target', 'new')
        ->call('apply')
        ->assertForbidden();
});

test('a processing import polls and shows the draft when ready', function () {
    $import = ResumeImport::factory()->processing()->create();

    $component = Livewire::actingAs($import->user)
        ->test('pages::resumes.import-review', ['import' => $import])
        ->assertSeeHtml('data-test="import-processing"')
        ->assertSet('draft', []);

    $import->update(['status' => ResumeImportStatus::Review, 'draft' => ResumeImport::factory()->raw()['draft']]);

    $component->call('refreshStatus')
        ->assertCount('draft.sections', 4);
});

test('an import can be discarded, deleting its file', function () {
    Storage::disk('local')->put('resume-imports/x.pdf', '%PDF-1.4');
    $import = ResumeImport::factory()->create(['file_path' => 'resume-imports/x.pdf']);

    Livewire::actingAs($import->user)
        ->test('pages::resumes.import-review', ['import' => $import])
        ->call('discard')
        ->assertRedirect(route('resumes.import'));

    expect(ResumeImport::count())->toBe(0)
        ->and(Storage::disk('local')->exists('resume-imports/x.pdf'))->toBeFalse();
});

test('expired drafts are pruned after 24 hours', function () {
    Storage::disk('local')->put('resume-imports/old.zip', 'PK');
    $expired = ResumeImport::factory()->create(['expires_at' => now()->subMinute(), 'file_path' => 'resume-imports/old.zip']);
    $fresh = ResumeImport::factory()->create();

    $this->artisan('model:prune', ['--model' => [ResumeImport::class]])->assertSuccessful();

    expect(ResumeImport::find($expired->id))->toBeNull()
        ->and(ResumeImport::find($fresh->id))->not->toBeNull()
        ->and(Storage::disk('local')->exists('resume-imports/old.zip'))->toBeFalse();
});

test('the draft and extracted text are encrypted at rest', function () {
    $import = ResumeImport::factory()->create();

    $raw = DB::table('resume_imports')->where('id', $import->id)->first();

    expect($raw->draft)->not->toContain('jane@example.com')
        ->and($raw->extracted_text)->not->toContain('Jane Doe');
});
