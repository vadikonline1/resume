<?php

use App\Enums\ResumeImportSource;
use App\Enums\ResumeImportStatus;
use App\Models\ResumeImport;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(fn () => Storage::fake('local'));

test('a Europass PDF is imported exactly from the attached XML', function () {
    $import = uploadImport(User::factory()->create(), importFixture('europass.pdf'));

    expect($import->status)->toBe(ResumeImportStatus::Review)
        ->and($import->source)->toBe(ResumeImportSource::EuropassPdf)
        ->and($import->detected_locale)->toBe('ro');

    $draft = $import->draft;
    expect($draft['personal'])->toMatchArray([
        'first_name' => 'Maria',
        'last_name' => 'Rusu',
        'email' => 'maria.rusu@example.com',
        'birth_date' => '1990-05-14',
        'city' => 'Chișinău',
        'nationality' => 'moldovenească',
    ]);

    expect(draftSection($draft, 'experience')['items'][0])->toMatchArray([
        'title' => 'Contabil-șef',
        'subtitle' => 'Exemplu Grup SRL',
        'start' => '2018-09',
        'current' => true,
        'description' => "Raportare financiară\nCoordonarea echipei de 4 contabili",
    ]);

    $languages = draftSection($draft, 'languages')['items'];
    expect($languages[0])->toMatchArray(['title' => 'Română', 'native' => true])
        ->and($languages[1]['title'])->toBe('Engleză')
        ->and(draftSection($draft, 'driving_licence')['items'][0]['title'])->toBe('B');
});

test('a PDF from the new Europass editor is imported from its XML', function () {
    $import = uploadImport(User::factory()->create(), importFixture('europass-candidate.pdf'));

    expect($import->source)->toBe(ResumeImportSource::EuropassPdf)
        ->and($import->draft['personal'])->toMatchArray(['first_name' => 'Elena', 'last_name' => 'Popa', 'email' => 'elena.popa@example.com'])
        ->and(draftSection($import->draft, 'experience')['items'][0])->toMatchArray(['title' => 'Logistics coordinator', 'subtitle' => 'Sample Logistics', 'start' => '2019-04', 'current' => true])
        ->and(collect(draftSection($import->draft, 'languages')['items'])->firstWhere('cefr', 'B2'))->not->toBeNull();
});

test('a LinkedIn profile PDF uses the dedicated parser', function () {
    $import = uploadImport(User::factory()->create(), importFixture('linkedin-profile.pdf'));

    expect($import->source)->toBe(ResumeImportSource::LinkedInPdf)
        ->and($import->draft['personal'])->toMatchArray([
            'first_name' => 'Ana',
            'last_name' => 'Ciobanu',
            'headline' => 'Senior PHP Developer at Example Soft',
            'email' => 'ana.ciobanu@example.com',
            'city' => 'Chișinău',
        ]);

    $experience = draftSection($import->draft, 'experience')['items'];
    expect($experience)->toHaveCount(3)
        ->and($experience[0])->toMatchArray(['title' => 'Senior PHP Developer', 'subtitle' => 'Example Soft', 'start' => '2021-03', 'current' => true])
        // Două funcții la aceeași companie (grupate de LinkedIn).
        ->and($experience[1])->toMatchArray(['title' => 'PHP Developer', 'subtitle' => 'Demo Labs SRL', 'start' => '2019-01', 'end' => '2021-02'])
        ->and($experience[2])->toMatchArray(['title' => 'Junior PHP Developer', 'subtitle' => 'Demo Labs SRL']);

    expect(collect(draftSection($import->draft, 'languages')['items'])->pluck('cefr', 'title')->all())
        ->toBe(['Romanian' => '', 'English' => 'C1', 'Russian' => 'B2'])
        ->and(draftSection($import->draft, 'education')['items'][0])->toMatchArray(['title' => "Bachelor's degree, Computer Science", 'start' => '2013-01', 'end' => '2017-01']);
});

test('a generic Romanian PDF is parsed with Romanian headings and periods', function () {
    $import = uploadImport(User::factory()->create(), importFixture('generic-ro.pdf'));

    expect($import->source)->toBe(ResumeImportSource::Pdf)
        ->and($import->detected_locale)->toBe('ro')
        ->and($import->draft['personal'])->toMatchArray([
            'first_name' => 'Ion',
            'last_name' => 'Popescu',
            'headline' => 'Inginer DevOps',
            'email' => 'ion.popescu@example.com',
            'phone' => '+373 69 555 444',
        ])
        ->and($import->draft['personal']['links'][0]['url'])->toBe('https://github.com/ion-example');

    $experience = draftSection($import->draft, 'experience')['items'];
    expect($experience)->toHaveCount(2)
        ->and($experience[0])->toMatchArray(['title' => 'Inginer DevOps', 'subtitle' => 'Cloud Exemplu SRL', 'location' => 'Chișinău, Moldova', 'start' => '2022-03', 'current' => true])
        ->and($experience[0]['description'])->toContain('Kubernetes')
        ->and($experience[1])->toMatchArray(['title' => 'Administrator de sistem', 'start' => '2018-09', 'end' => '2022-02']);

    expect(collect(draftSection($import->draft, 'languages')['items'])->keyBy('title')['Română']['native'])->toBeTrue()
        ->and(collect(draftSection($import->draft, 'digital_skills')['items'])->pluck('title')->all())->toContain('Kubernetes', 'Terraform');
});

test('a generic Russian PDF is parsed with Russian headings and dates', function () {
    $import = uploadImport(User::factory()->create(), importFixture('generic-ru.pdf'));

    expect($import->detected_locale)->toBe('ru')
        ->and($import->draft['personal'])->toMatchArray(['first_name' => 'Ольга', 'last_name' => 'Смирнова', 'email' => 'olga.smirnova@example.com']);

    $experience = draftSection($import->draft, 'experience')['items'];
    expect($experience[0])->toMatchArray(['title' => 'Руководитель проектов', 'subtitle' => 'ООО «Пример Софт»', 'start' => '2020-01', 'current' => true])
        ->and($experience[1])->toMatchArray(['start' => '2016-09', 'end' => '2019-12'])
        ->and(collect(draftSection($import->draft, 'languages')['items'])->pluck('native', 'title')->all())->toBe(['Русский' => true, 'Английский' => false]);
});

test('a scanned PDF without text fails with a clear message', function () {
    $import = uploadImport(User::factory()->create(['locale' => 'en']), importFixture('scanned.pdf'));

    expect($import->status)->toBe(ResumeImportStatus::Failed)
        ->and($import->error)->toContain('no text')
        ->and($import->file_path)->toBeNull();
});

test('a PDF over the page limit is rejected', function () {
    $import = uploadImport(User::factory()->create(['locale' => 'ru']), importFixture('too-many-pages.pdf'));

    expect($import->status)->toBe(ResumeImportStatus::Failed)
        ->and($import->error)->toBe('В PDF 11 страниц; лимит — 10.'); // în limba persoanei
});

test('the uploaded file is deleted after processing', function () {
    $import = uploadImport(User::factory()->create(), importFixture('generic-ro.pdf'));

    expect($import->file_path)->toBeNull()
        ->and(Storage::disk('local')->allFiles('resume-imports'))->toBe([]);
});

test('files that are not PDF or ZIP are refused', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test('pages::resumes.import')
        ->set('file', UploadedFile::fake()->createWithContent('cv.pdf', 'just text, not a pdf'))
        ->call('startImport')
        ->assertHasErrors('file');

    Livewire::actingAs($user)
        ->test('pages::resumes.import')
        ->set('file', UploadedFile::fake()->create('cv.docx', 10))
        ->call('startImport')
        ->assertHasErrors('file');

    expect(ResumeImport::count())->toBe(0);
});

test('the daily import limit is enforced', function () {
    config(['resumes.import.daily_limit' => 2]);
    $user = User::factory()->create();
    ResumeImport::factory()->count(2)->for($user)->create();

    Livewire::actingAs($user)
        ->test('pages::resumes.import')
        ->set('file', importFixture('generic-ro.pdf'))
        ->call('startImport')
        ->assertHasErrors('file');

    expect(ResumeImport::count())->toBe(2);
});

test('company accounts and guests cannot import', function () {
    $this->get(route('resumes.import'))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->company()->create())
        ->get(route('resumes.import'))
        ->assertForbidden();
});
