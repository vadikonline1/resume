<?php

use App\Enums\ResumeImportSource;
use App\Enums\ResumeImportStatus;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('local'));

/**
 * Arhivă ZIP construită în test (pentru cazurile de eroare).
 *
 * @param  array<string, string>  $files
 */
function zipUpload(array $files, string $name = 'linkedin.zip'): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'zip');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    foreach ($files as $entry => $content) {
        $zip->addFromString($entry, $content);
    }
    $zip->close();

    return UploadedFile::fake()->createWithContent($name, (string) file_get_contents($path));
}

test('the LinkedIn archive is mapped to CV sections', function () {
    $user = User::factory()->create(['locale' => 'en']);

    $import = uploadImport($user, importFixture('linkedin-export.zip'));

    expect($import->status)->toBe(ResumeImportStatus::Review)
        ->and($import->source)->toBe(ResumeImportSource::LinkedInZip)
        ->and($import->extractor)->toBe('heuristic')
        ->and($import->file_path)->toBeNull();

    $draft = $import->draft;
    expect($draft['personal'])->toMatchArray([
        'first_name' => 'Ana',
        'last_name' => 'Ciobanu',
        'headline' => 'Senior PHP Developer at Example Soft',
        'email' => 'ana.ciobanu@example.com', // adresa principală, nu cea veche
        'phone' => '+373 69 123 456',
        'city' => 'Chișinău',
        'country' => 'Moldova',
    ])->and($draft['personal']['links'])->toHaveCount(2);

    $experience = draftSection($draft, 'experience');
    expect($experience['items'])->toHaveCount(2)
        ->and($experience['items'][0])->toMatchArray([
            'title' => 'Senior PHP Developer',
            'subtitle' => 'Example Soft',
            'location' => 'Chișinău, Moldova',
            'start' => '2021-03',
            'end' => '',
            'current' => true,
        ])
        ->and($experience['items'][1])->toMatchArray(['start' => '2017-06', 'end' => '2021-02', 'current' => false]);

    $languages = collect(draftSection($draft, 'languages')['items'])->keyBy('title');
    expect($languages['Romanian']['native'])->toBeTrue()
        ->and($languages['English']['cefr'])->toBe('C1')
        ->and($languages['Russian']['cefr'])->toBe('B2')
        ->and($languages['French']['cefr'])->toBe('A2');

    expect(collect(draftSection($draft, 'skills')['items'])->pluck('title')->all())->toBe(['PHP', 'Laravel', 'PostgreSQL', 'Docker'])
        ->and(draftSection($draft, 'summary')['items'][0]['description'])->toContain('REST APIs')
        ->and(draftSection($draft, 'education')['items'][0])->toMatchArray(['title' => "Bachelor's degree, Computer Science", 'subtitle' => 'Technical University of Moldova'])
        ->and(draftSection($draft, 'certificates')['items'][0])->toMatchArray(['title' => 'Zend Certified PHP Engineer', 'subtitle' => 'Zend'])
        ->and(draftSection($draft, 'projects')['items'][0]['url'])->toBe('https://github.com/example/cv')
        ->and(draftSection($draft, 'volunteering')['items'][0])->toMatchArray(['title' => 'Mentor', 'subtitle' => 'Code Club Moldova']);

    $custom = collect($draft['sections'])->where('type', 'custom')->pluck('title')->all();
    expect($custom)->toBe(['Courses', 'Honors and awards']);
});

test('private parts of the archive (messages, connections) are never read', function () {
    $import = uploadImport(User::factory()->create(), importFixture('linkedin-export.zip'));

    expect($import->extracted_text)->not->toContain('Private message')
        ->and($import->extracted_text)->not->toContain('ion-example')
        ->and(json_encode($import->draft))->not->toContain('Private message');
});

test('older exports with different headers and a notes preamble are tolerated', function () {
    $import = uploadImport(User::factory()->create(), zipUpload([
        'Basic_LinkedInDataExport/Profile.csv' => "\xEF\xBB\xBFNotes:\n\"Exported profile\"\n\nFirst Name,Last Name,Headline\nIon,Test,QA engineer\n",
        'Basic_LinkedInDataExport/Positions.csv' => "Company Name,Title,Started On,Finished On\nAcme,QA engineer,2020-05,\n",
        'Basic_LinkedInDataExport/Skills.csv' => "Skill\nSelenium\n",
    ]));

    expect($import->status)->toBe(ResumeImportStatus::Review)
        ->and($import->draft['personal']['first_name'])->toBe('Ion')
        ->and(draftSection($import->draft, 'experience')['items'][0])->toMatchArray(['title' => 'QA engineer', 'subtitle' => 'Acme', 'start' => '2020-05', 'current' => true])
        ->and(draftSection($import->draft, 'skills')['items'][0]['title'])->toBe('Selenium');
});

test('a zip bomb is rejected without unpacking it', function () {
    $import = uploadImport(User::factory()->create(['locale' => 'en']), zipUpload([
        'Profile.csv' => "First Name,Last Name\nA,B\n",
        'Positions.csv' => "Company Name,Title\n".str_repeat('A', 8 * 1024 * 1024),
    ]));

    expect($import->status)->toBe(ResumeImportStatus::Failed)
        ->and($import->error)->toContain('too large')
        ->and($import->file_path)->toBeNull();
});

test('entries with path traversal are skipped', function () {
    $import = uploadImport(User::factory()->create(), zipUpload([
        '../../evil/Profile.csv' => "First Name,Last Name\nEvil,Person\n",
        'Profile.csv' => "First Name,Last Name\nGood,Person\n",
    ]));

    expect($import->status)->toBe(ResumeImportStatus::Review)
        ->and($import->draft['personal']['first_name'])->toBe('Good')
        ->and($import->warnings)->toHaveCount(1);
});

test('an archive without LinkedIn files fails with a clear message', function () {
    $import = uploadImport(User::factory()->create(['locale' => 'en']), zipUpload(['notes.txt' => 'hello']));

    expect($import->status)->toBe(ResumeImportStatus::Failed)
        ->and($import->error)->toContain('LinkedIn');
});
