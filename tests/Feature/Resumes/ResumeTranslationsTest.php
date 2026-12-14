<?php

use App\Enums\ResumeSectionType;
use App\Models\Resume;
use App\Models\ResumeItem;
use App\Models\User;
use App\Resumes\ResumeRenderer;
use App\Resumes\ResumeTranslations;
use Livewire\Livewire;

/**
 * CV RO (principal) + EN + RU: titlu profesional, rezumat și un loc de muncă, traduse doar parțial în engleză.
 */
function translationResume(string $fallback = 'default'): Resume
{
    $resume = Resume::factory()->initialized()->create([
        'default_locale' => 'ro',
        'enabled_locales' => ['ro', 'en', 'ru'],
        'translation_fallback' => $fallback,
    ]);
    $resume->personal->update(['first_name' => 'Ion', 'last_name' => 'Popescu']);
    $resume->personal->setTranslations('headline', ['ro' => 'Dezvoltator web', 'en' => 'Web developer'])->save();

    $summary = $resume->sections()->where('type', ResumeSectionType::Summary)->firstOrFail();
    $about = new ResumeItem(['description' => ['ro' => 'Despre mine, pe scurt.']]);
    $about->section_id = $summary->id;
    $about->save();

    $experience = $resume->sections()->where('type', ResumeSectionType::Experience)->firstOrFail();
    $job = new ResumeItem([
        'title' => ['ro' => 'Programator', 'en' => 'Programmer'],
        'subtitle' => ['ro' => 'Firma SRL'],
        'location' => ['ro' => 'Chișinău'],
        'description' => ['ro' => 'Am scris cod.'],
        'start_date' => '2020-01-01',
        'is_current' => true,
    ]);
    $job->section_id = $experience->id;
    $job->save();

    return $resume->fresh();
}

function translationHtml(Resume $resume, string $locale): string
{
    $renderer = app(ResumeRenderer::class);

    return $renderer->html($renderer->viewModel($resume->fresh(), $locale));
}

test('completion counts the main language fields translated in each language', function () {
    $resume = translationResume();

    // 6 câmpuri cu text în RO: titlu profesional, rezumat, funcție, angajator, localitate, descriere.
    expect(ResumeTranslations::completion($resume))->toBe(['ro' => 100, 'en' => 33, 'ru' => 0]);
});

test('completion ignores empty fields and is 100% when everything is translated', function () {
    $resume = translationResume();

    foreach (ResumeTranslations::fields($resume) as $field) {
        $text = ResumeTranslations::value($field, 'ro');
        if ($text !== '') {
            ResumeTranslations::save($resume, $field, 'en', $text.' (EN)');
        }
    }

    expect(ResumeTranslations::completion($resume->fresh()))->toMatchArray(['en' => 100, 'ru' => 0]);
});

test('a CV with no text counts as complete', function () {
    $resume = Resume::factory()->initialized()->create(['enabled_locales' => ['ro', 'en']]);

    expect(ResumeTranslations::completion($resume))->toBe(['ro' => 100, 'en' => 100]);
});

test('the owner opens the translation editor with the source next to the target', function () {
    $resume = translationResume();

    $this->actingAs($resume->user)
        ->get(route('resumes.translate', $resume))
        ->assertOk()
        ->assertSee('data-test="completion-en"', false)
        ->assertSee('EN: 33%')
        ->assertSee('RU: 0%')
        ->assertSee('Am scris cod.')
        ->assertSee('Programmer');
});

test('other users and admins cannot open the translation editor', function () {
    $resume = translationResume();

    $this->get(route('resumes.translate', $resume))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route('resumes.translate', $resume))->assertForbidden();
    $this->actingAs(User::factory()->admin()->create())->get(route('resumes.translate', $resume))->assertForbidden();
});

test('the target language comes from the address when it is enabled', function () {
    $resume = translationResume();

    $this->actingAs($resume->user);

    Livewire::withQueryParams(['lang' => 'ru'])->test('pages::resumes.translate', ['resume' => $resume])
        ->assertSet('sourceLocale', 'ro')
        ->assertSet('targetLocale', 'ru');

    Livewire::withQueryParams(['lang' => 'de'])->test('pages::resumes.translate', ['resume' => $resume])
        ->assertSet('targetLocale', 'en');
});

test('translating a field saves it in the target language only', function () {
    $resume = translationResume();
    $job = ResumeItem::where('title->ro', 'Programator')->firstOrFail();

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.translate', ['resume' => $resume])
        ->set('targetLocale', 'ru')
        ->set("values.i{$job->id}_title", '  Программист  ')
        ->assertHasNoErrors()
        ->assertSet("values.i{$job->id}_title", 'Программист');

    $job->refresh();
    expect($job->getTranslation('title', 'ru', false))->toBe('Программист')
        ->and($job->getTranslation('title', 'ro', false))->toBe('Programator')
        ->and($job->getTranslation('title', 'en', false))->toBe('Programmer');
});

test('clearing a translation removes it', function () {
    $resume = translationResume();

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.translate', ['resume' => $resume])
        ->set('values.p_headline', '');

    expect($resume->personal->fresh()->getTranslation('headline', 'en', false))->toBe('')
        ->and($resume->personal->fresh()->getTranslation('headline', 'ro', false))->toBe('Dezvoltator web');
});

test('required main language fields cannot be emptied', function () {
    $resume = translationResume();
    $job = ResumeItem::where('title->ro', 'Programator')->firstOrFail();

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.translate', ['resume' => $resume])
        ->set('sourceLocale', 'en')
        ->set('targetLocale', 'ro')
        ->set("values.i{$job->id}_title", '')
        ->assertHasErrors("values.i{$job->id}_title")
        ->assertSet("values.i{$job->id}_title", 'Programator');

    expect($job->fresh()->getTranslation('title', 'ro', false))->toBe('Programator');
});

test('too long translations are refused and descriptions keep only safe HTML', function () {
    $resume = translationResume();
    $job = ResumeItem::where('title->ro', 'Programator')->firstOrFail();

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.translate', ['resume' => $resume])
        ->set("values.i{$job->id}_title", str_repeat('a', 151))
        ->assertHasErrors("values.i{$job->id}_title")
        ->set("values.i{$job->id}_title", '<i>Programmer</i>')
        ->set("values.i{$job->id}_description", '<script>alert(1)</script>Wrote <b onclick="x()">code</b>')
        ->assertHasNoErrors("values.i{$job->id}_description");

    $job->refresh();
    expect($job->getTranslation('title', 'en', false))->toBe('Programmer')
        // Descrierea vine din editorul WYSIWYG: scriptul dispare cu totul, formatarea sigură rămâne.
        ->and($job->getTranslation('description', 'en', false))->toBe('Wrote <b>code</b>');
});

test('unknown fields and fields of other CVs cannot be changed', function () {
    $resume = translationResume();
    $other = translationResume();
    $foreign = ResumeItem::whereHas('section', fn ($q) => $q->where('resume_id', $other->id))->firstOrFail();

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.translate', ['resume' => $resume])
        ->set("values.i{$foreign->id}_title", 'Hacked')
        ->assertNotFound();

    expect($foreign->fresh()->getTranslation('title', 'en', false))->not->toBe('Hacked');
});

test('copying the original fills the target with the source text', function () {
    $resume = translationResume();
    $job = ResumeItem::where('title->ro', 'Programator')->firstOrFail();

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.translate', ['resume' => $resume])
        ->call('copySource', "i{$job->id}_location")
        ->assertSet("values.i{$job->id}_location", 'Chișinău');

    expect($job->fresh()->getTranslation('location', 'en', false))->toBe('Chișinău');
});

test('source and target are always different languages and can be swapped', function () {
    $resume = translationResume();

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.translate', ['resume' => $resume])
        ->set('targetLocale', 'ro')
        ->assertSet('targetLocale', 'ro')
        ->assertSet('sourceLocale', 'en')
        ->call('swap')
        ->assertSet('sourceLocale', 'ro')
        ->assertSet('targetLocale', 'en')
        ->assertSet('values.p_headline', 'Web developer')
        ->set('targetLocale', 'de')
        ->assertSet('sourceLocale', 'ro')
        ->assertSet('targetLocale', 'en');
});

test('the untranslated filter shows only the missing fields', function () {
    $resume = translationResume();

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.translate', ['resume' => $resume])
        ->set('onlyMissing', true)
        ->assertSee('Am scris cod.')
        ->assertDontSee('Dezvoltator web');
});

test('a CV with one language explains how to add more', function () {
    $resume = Resume::factory()->initialized()->create();

    $this->actingAs($resume->user)
        ->get(route('resumes.translate', $resume))
        ->assertOk()
        ->assertSee('data-test="no-languages"', false);
});

test('by default untranslated fields show the main language text', function () {
    $resume = translationResume();

    $html = translationHtml($resume, 'en');

    expect($html)->toContain('Web developer')
        ->toContain('Programmer')
        ->toContain('Firma SRL')
        ->toContain('Am scris cod.')
        ->toContain('Despre mine, pe scurt.');
});

test('with the hide setting untranslated fields and entries are left out', function () {
    $resume = translationResume('hide');

    $en = translationHtml($resume, 'en');
    expect($en)->toContain('Web developer')
        ->toContain('Programmer')
        ->not->toContain('Firma SRL')
        ->not->toContain('Am scris cod.')
        // Rezumatul netradus dispare cu totul.
        ->not->toContain('Despre mine, pe scurt.');

    // În rusă nu e tradus nimic: nici titlul profesional, nici locul de muncă.
    $ru = translationHtml($resume, 'ru');
    expect($ru)->not->toContain('Dezvoltator web')
        ->not->toContain('Programator')
        ->toContain('Popescu');

    // Limba principală rămâne completă.
    expect(translationHtml($resume, 'ro'))->toContain('Firma SRL')->toContain('Am scris cod.');
});

test('the hide setting also applies to the public page and the PDF', function () {
    $resume = translationResume('hide');
    $resume->update(['privacy' => array_merge(Resume::defaultPrivacy(), ['mode' => 'public'])]);

    $this->get("/en/cv/{$resume->slug}")->assertOk()->assertSee('Programmer')->assertDontSee('Am scris cod.');
    $this->get("/ro/cv/{$resume->slug}")->assertOk()->assertSee('Am scris cod.');
    $this->get("/en/cv/{$resume->slug}/pdf")->assertOk()->assertHeader('content-type', 'application/pdf');
});

test('the fallback setting is changed from the translation editor', function () {
    $resume = translationResume();

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.translate', ['resume' => $resume])
        ->set('fallback', 'hide');
    expect($resume->fresh()->translation_fallback)->toBe('hide');

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.translate', ['resume' => $resume])
        ->set('fallback', 'nonsense')
        ->assertSet('fallback', 'hide');
    expect($resume->fresh()->translation_fallback)->toBe('hide');
});

test('the fallback setting is changed from the CV settings', function () {
    $resume = translationResume();

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.edit', ['resume' => $resume])
        ->set('translationFallback', 'hide')
        ->call('saveSettings')
        ->assertHasNoErrors();
    expect($resume->fresh()->translation_fallback)->toBe('hide');

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.edit', ['resume' => $resume])
        ->set('translationFallback', 'other')
        ->call('saveSettings')
        ->assertHasErrors('translationFallback');
});

test('disabled languages redirect to the main language on the public page', function () {
    $resume = translationResume();
    $resume->update(['enabled_locales' => ['ro', 'en'], 'privacy' => array_merge(Resume::defaultPrivacy(), ['mode' => 'public'])]);

    $this->get("/ru/cv/{$resume->slug}")->assertRedirect("/ro/cv/{$resume->slug}");
    $this->get("/ru/cv/{$resume->slug}/pdf")->assertRedirect();

    // Selectorul de limbă și hreflang conțin doar limbile activate.
    $this->get("/en/cv/{$resume->slug}")
        ->assertOk()
        ->assertSee('hreflang="en"', false)
        ->assertDontSee('hreflang="ru"', false)
        ->assertDontSee("/ru/cv/{$resume->slug}", false);
});

test('disabled languages are not offered in the translation editor', function () {
    $resume = translationResume();
    $resume->update(['enabled_locales' => ['ro', 'en']]);

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.translate', ['resume' => $resume])
        ->set('targetLocale', 'ru')
        ->assertSet('targetLocale', 'en');

    expect(ResumeTranslations::completion($resume->fresh()))->toBe(['ro' => 100, 'en' => 33]);
});

test('the CV list and the editor show the completion per language', function () {
    $resume = translationResume();

    $this->actingAs($resume->user)
        ->get(route('resumes.index'))
        ->assertOk()
        ->assertSee('EN 33%')
        ->assertSee('RU 0%')
        ->assertSee(route('resumes.translate', ['resume' => $resume, 'lang' => 'en']), false);

    $this->get(route('resumes.edit', $resume))
        ->assertOk()
        ->assertSee('EN 33%')
        ->assertSee('data-test="resume-translate"', false);
});

test('duplicated CVs keep the translations and the fallback setting', function () {
    $resume = translationResume('hide');

    $copy = $resume->duplicate('Copie');

    expect($copy->translation_fallback)->toBe('hide')
        ->and(ResumeTranslations::completion($copy))->toBe(['ro' => 100, 'en' => 33, 'ru' => 0]);
});
