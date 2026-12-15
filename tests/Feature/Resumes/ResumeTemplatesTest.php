<?php

use App\Enums\ResumeSectionType;
use App\Models\Resume;
use App\Models\ResumeItem;
use App\Models\User;
use App\Resumes\ResumeRenderer;
use App\Resumes\ResumeTemplates;
use Database\Seeders\DemoResumeSeeder;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Smalot\PdfParser\Parser;

function demoResume(): Resume
{
    $user = User::factory()->create(['name' => 'Test User', 'email' => 'demo@example.com']);
    (new DemoResumeSeeder)->run($user);

    return $user->resumes()->firstOrFail();
}

function pdfText(string $pdf): string
{
    return (new Parser)->parseContent($pdf)->getText();
}

function renderer(): ResumeRenderer
{
    return app(ResumeRenderer::class);
}

/** Textele demo care trebuie să apară în fiecare limbă (antet, titlu de secțiune tradus, element). */
dataset('demo locales', [
    'ro' => ['ro', 'Dezvoltator PHP / Laravel', 'Experiență profesională', 'Dezvoltator backend', 'Limba maternă'],
    'ru' => ['ru', 'Разработчик PHP / Laravel', 'Опыт работы', 'Backend-разработчик', 'Родной язык'],
    'en' => ['en', 'PHP / Laravel developer', 'Work experience', 'Backend developer', 'Mother tongue'],
]);

test('the config lists nine templates, each with its views and thumbnail', function () {
    expect(ResumeTemplates::keys())->toBe(['europass', 'classic', 'modern', 'minimal', 'creative', 'navy', 'sand', 'violet', 'slate']);

    foreach (ResumeTemplates::all() as $key => $template) {
        expect(view()->exists("templates.{$key}.show"))->toBeTrue()
            ->and(view()->exists("templates.{$key}.pdf"))->toBeTrue()
            ->and(public_path($template['preview']))->toBeFile();
    }
});

test('the templates with a header or a page band declare them in the config', function () {
    expect(ResumeTemplates::pageHeader('navy'))->toBe(['height_mm' => 56, 'color' => '#1f2a44'])
        ->and(ResumeTemplates::pageBand('navy'))->toMatchArray(['side' => 'left', 'color' => '#ebe8e3'])
        ->and(ResumeTemplates::pageHeader('violet'))->toBe(['height_mm' => 62])
        ->and(ResumeTemplates::pageHeader('europass'))->toBeNull()
        ->and(ResumeTemplates::pageBand('europass'))->toBeNull();
});

test('a template with a fixed sidebar color draws it, not the accent', function () {
    $cv = renderer()->viewModel(demoResume(), 'ro', 'sand', '#7c4a2d');

    expect($cv->accent)->toBe('#7c4a2d');
    expect(renderer()->html($cv))->toContain('#efe9e2')->toContain('#7c4a2d');
});

test('every template renders the demo CV as HTML in every language', function (string $locale, string $headline, string $section, string $item, string $native) {
    $resume = demoResume();

    foreach (ResumeTemplates::keys() as $key) {
        $html = renderer()->html(renderer()->viewModel($resume, $locale, $key));

        expect($html)
            ->toContain('data-template="'.$key.'"')
            ->toContain('lang="'.$locale.'"')
            ->toContain('Test User')
            ->toContain(e($headline))
            ->toContain(e($section))
            ->toContain(e($item))
            ->toContain(e($native));
    }
})->with('demo locales');

test('the language table in the Europass template uses the CEFR grid in the CV language', function () {
    $html = renderer()->html(renderer()->viewModel(demoResume(), 'ru', 'europass'));

    expect($html)->toContain('cv-langs-grid')->toContain('Аудирование')->toContain('C1');
});

test('every template exports a PDF with the text in every language, Cyrillic included', function (string $locale, string $headline, string $section, string $item) {
    $resume = demoResume();

    foreach (ResumeTemplates::keys() as $key) {
        $pdf = renderer()->pdf(renderer()->viewModel($resume, $locale, $key));
        $text = pdfText($pdf);

        expect($pdf)->toStartWith('%PDF-')
            ->and($text)->toContain('Test User')
            ->and($text)->toContain($headline)
            ->and(mb_strtoupper($text))->toContain(mb_strtoupper($section))
            ->and($text)->toContain($item);
    }
})->with('demo locales');

test('Romanian diacritics survive in the PDF', function () {
    $resume = demoResume();
    $resume->personal->update(['city' => 'Bălți', 'country' => 'Țara Științelor']);

    $text = pdfText(renderer()->pdf(renderer()->viewModel($resume->fresh(), 'ro', 'classic')));

    expect($text)->toContain('Bălți')->toContain('Țara Științelor');
});

test('the photo is embedded in the PDF and shown in the HTML', function () {
    Storage::fake('local');
    $resume = demoResume();

    $image = imagecreatetruecolor(120, 120);
    ob_start();
    imagejpeg($image);
    Storage::disk('local')->put('resume-photos/demo.jpg', (string) ob_get_clean());
    $resume->forceFill(['photo_path' => 'resume-photos/demo.jpg'])->save();

    foreach (['europass', 'modern', 'creative'] as $key) {
        $cv = renderer()->viewModel($resume, 'ro', $key);
        expect(renderer()->html($cv, 'https://example.test/photo.jpg'))->toContain('https://example.test/photo.jpg');

        $pdf = renderer()->pdf(renderer()->viewModel($resume, 'ro', $key));
        expect($pdf)->toContain('/Subtype /Image');
    }
});

test('hidden sections and empty sections are left out', function () {
    $resume = demoResume();
    $resume->sections()->where('type', ResumeSectionType::Education->value)->update(['is_visible' => false]);

    $html = renderer()->html(renderer()->viewModel($resume->fresh(), 'en', 'europass'));

    expect($html)->not->toContain('Bachelor in computer science')
        ->not->toContain('Education and training')
        ->not->toContain('>Skills<');
});

test('content is escaped in every template', function () {
    $resume = demoResume();
    $item = ResumeItem::whereHas('section', fn ($query) => $query->where('type', ResumeSectionType::Experience->value))->firstOrFail();
    $item->setTranslation('title', 'en', '<script>alert(1)</script>')->save();
    $resume->personal->update(['links' => [['label' => 'x', 'url' => 'javascript:alert(1)']]]);

    foreach (ResumeTemplates::keys() as $key) {
        $html = renderer()->html(renderer()->viewModel($resume->fresh(), 'en', $key));

        expect($html)->not->toContain('<script>alert(1)</script>')
            ->toContain('&lt;script&gt;')
            ->not->toContain('javascript:alert');
    }
});

test('privacy settings remove hidden personal data from HTML and PDF', function () {
    $resume = demoResume();
    $resume->personal->update(['address' => 'Strada Secretă 7', 'birth_date' => '1990-01-02']);
    $privacy = array_merge(Resume::defaultPrivacy(), ['show_last_name' => false]);

    foreach (ResumeTemplates::keys() as $key) {
        $cv = renderer()->viewModel($resume->fresh(), 'ro', $key, privacy: $privacy);
        $html = renderer()->html($cv);
        $text = pdfText(renderer()->pdf(renderer()->viewModel($resume->fresh(), 'ro', $key, privacy: $privacy)));

        foreach ([$html, $text] as $output) {
            expect($output)->not->toContain('demo@example.com')
                ->not->toContain('+373 69 000 000')
                ->not->toContain('Strada Secretă')
                ->not->toContain('1990-01-02')
                ->not->toContain('User')
                ->toContain('Test U.');
        }
    }
});

test('the owner sees the full contact data', function () {
    $html = renderer()->html(renderer()->viewModel(demoResume(), 'ro', 'modern'));

    expect($html)->toContain('demo@example.com')->toContain('+373 69 000 000');
});

test('rendering does not change the interface language', function () {
    App::setLocale('en');

    renderer()->html(renderer()->viewModel(demoResume(), 'ru', 'classic'));

    expect(App::getLocale())->toBe('en');
});

test('the accent color is applied only when the template allows it', function () {
    $resume = demoResume();

    expect(renderer()->viewModel($resume, 'ro', 'modern', '#0f766e')->accent)->toBe('#0f766e')
        ->and(renderer()->viewModel($resume, 'ro', 'modern', '#ff0000')->accent)->toBe('#1e3a8a')
        ->and(renderer()->viewModel($resume, 'ro', 'minimal', '#0f766e')->accent)->toBeNull()
        ->and(renderer()->viewModel($resume, 'ro', 'unknown')->template)->toBe('europass');
});

test('the owner downloads the PDF in an enabled language', function () {
    $resume = demoResume();

    $response = $this->actingAs($resume->user)->get(route('resumes.pdf', ['resume' => $resume, 'lang' => 'ru']));

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', 'attachment; filename="test-user-cv-ru.pdf"');
    expect(pdfText($response->getContent()))->toContain('ОПЫТ РАБОТЫ');
});

test('a language that is not enabled falls back to the main language', function () {
    $resume = demoResume();
    $resume->update(['enabled_locales' => ['ro']]);

    $this->actingAs($resume->user)
        ->get(route('resumes.pdf', ['resume' => $resume, 'lang' => 'ru', 'inline' => 1]))
        ->assertOk()
        ->assertHeader('Content-Disposition', 'inline; filename="test-user-cv-ro.pdf"');
});

test('only the owner and admins can download the PDF', function () {
    $resume = demoResume();

    $this->get(route('resumes.pdf', $resume))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route('resumes.pdf', $resume))->assertForbidden();
    $this->actingAs(User::factory()->admin()->create())->get(route('resumes.pdf', $resume))->assertOk();
});

test('the editor shows the template picker and switches the template', function () {
    $resume = demoResume();

    $this->actingAs($resume->user)->get(route('resumes.edit', $resume))
        ->assertOk()
        ->assertSee('data-test="template-picker"', false)
        ->assertSee('data-template="europass"', false)
        ->assertSee(route('resumes.pdf', ['resume' => $resume, 'lang' => 'ro']), false);

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.edit', ['resume' => $resume])
        ->call('chooseTemplate', 'modern')
        ->assertSee('data-template="modern"', false)
        ->assertSee('data-test="template-colors"', false)
        ->call('chooseColor', '#0f766e');

    expect($resume->fresh())
        ->template_key->toBe('modern')
        ->template_color->toBe('#0f766e');

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.edit', ['resume' => $resume])
        ->call('chooseTemplate', 'classic')
        ->assertDontSee('data-test="template-colors"', false);

    expect($resume->fresh())->template_key->toBe('classic')->template_color->toBeNull();
});

test('unknown templates and colors are rejected', function () {
    $resume = demoResume();
    $resume->update(['template_key' => 'modern']);

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.edit', ['resume' => $resume])
        ->call('chooseTemplate', 'nope')
        ->assertStatus(422);

    Livewire::actingAs($resume->user)
        ->test('pages::resumes.edit', ['resume' => $resume])
        ->call('chooseColor', '#ff0000')
        ->assertStatus(422);

    expect($resume->fresh())->template_key->toBe('modern')->template_color->toBeNull();
});
