<?php

use App\Gdpr\PersonalDataExport;
use App\Models\Conversation;
use App\Models\JobApplication;
use App\Models\JobPost;
use App\Models\Resume;
use App\Models\User;
use Database\Seeders\DemoResumeSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => Storage::fake('local'));

/**
 * Deschide arhiva descărcată și întoarce lista fișierelor ei și conținutul data.json.
 *
 * @return array{names: list<string>, data: array<string, mixed>}
 */
function readExport(string $path): array
{
    $zip = new ZipArchive;
    expect($zip->open($path))->toBeTrue();

    $names = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $names[] = $zip->getNameIndex($i);
    }

    $data = json_decode((string) $zip->getFromName('data.json'), true, 512, JSON_THROW_ON_ERROR);
    $zip->close();

    return ['names' => $names, 'data' => $data];
}

test('the export requires the password to be confirmed', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('data-export.download'))
        ->assertRedirect(route('password.confirm'));
});

test('the export is a ZIP with the data, every CV in every language and the photos', function () {
    $user = User::factory()->create(['name' => 'Ion Popescu', 'email' => 'ion@example.com']);
    (new DemoResumeSeeder)->run($user);

    $resume = $user->resumes()->firstOrFail();
    $resume->personal->update(['email' => 'secret-mail@example.com', 'phone' => '+373 600 000']);
    $resume->forceFill(['photo_path' => 'resume-photos/demo.jpg'])->save();
    Storage::disk('local')->put('resume-photos/demo.jpg', 'fake-jpeg');

    $response = $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('data-export.download'));

    $response->assertOk();
    $response->assertHeader('content-type', 'application/zip');
    expect($response->headers->get('content-disposition'))->toContain('resume-data-');

    $path = $response->baseResponse->getFile()->getPathname();
    $export = readExport($path);

    expect($export['names'])->toContain('data.json');
    expect($export['names'])->toContain('photos/'.$resume->slug.'.jpg');

    $pdfs = array_filter($export['names'], fn (string $name) => str_starts_with($name, 'cv/') && str_ends_with($name, '.pdf'));
    expect(count($pdfs))->toBe(count($resume->enabled_locales));

    $data = $export['data'];
    expect($data['account']['email'])->toBe('ion@example.com');
    expect($data['resumes'])->toHaveCount(1);

    $cv = $data['resumes'][0];
    expect($cv['personal']['email'])->toBe('secret-mail@example.com');
    expect($cv['personal']['phone'])->toBe('+373 600 000');
    expect($cv['has_photo'])->toBeTrue();
    expect($cv)->not->toHaveKey('photo_path');
    expect($cv['sections'])->not->toBeEmpty();
    expect($cv['personal']['headline'])->toHaveKeys(['ro', 'en', 'ru']);
});

test('the export contains the sent emails without any visitor identifiers', function () {
    $user = User::factory()->create();
    (new DemoResumeSeeder)->run($user);

    $response = $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('data-export.download'));

    $data = readExport($response->baseResponse->getFile()->getPathname())['data'];

    expect($data['emails_sent'])->toBeArray();
    expect(json_encode($data))->not->toContain('visitor_hash');
    expect(json_encode($data))->not->toContain('tracking_token');
});

test('the privacy settings page links the export, the deletion and the legal pages', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('privacy.edit'))
        ->assertOk()
        ->assertSee(route('data-export.download'), false)
        ->assertSee(route('profile.edit'), false);
});

test('the export has the applications with their timeline and the conversations', function () {
    $user = User::factory()->create();
    $resume = Resume::factory()->initialized()->create(['user_id' => $user->id]);
    $job = JobPost::factory()->create();
    JobApplication::query()->create(['job_post_id' => $job->id, 'user_id' => $user->id, 'resume_id' => $resume->id, 'message' => 'Salut']);
    $conversation = Conversation::query()->create(['company_id' => $job->company_id, 'user_id' => $user->id]);
    $conversation->messages()->create(['from_company' => true, 'body' => 'Bun venit']);
    $job->delete();

    $data = (new PersonalDataExport)->data($user);

    expect($data['job_applications'][0])->message->toBe('Salut')->status->toBe('pending')
        ->and($data['job_applications'][0]['timeline'][0]['type'])->toBe('applied')
        ->and($data['conversations'][0]['messages'][0]['body'])->toBe('Bun venit');
});
