<?php

use App\Models\Company;
use App\Models\ResumeImport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Testele de feature rulează pe TestCase-ul aplicației, cu baza de date
| resetată între teste (SQLite în memorie local, MySQL în CI).
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/*
| Fixturile de import (tests/Fixtures/imports, generate cu generate.py; toate datele sunt fictive).
*/
function importFixture(string $name, ?string $uploadName = null): UploadedFile
{
    $path = __DIR__.'/Fixtures/imports/'.$name;

    return UploadedFile::fake()->createWithContent($uploadName ?? $name, (string) file_get_contents($path));
}

/**
 * Încarcă un fișier prin ecranul de import (coada e „sync” în teste) și întoarce importul procesat.
 */
function uploadImport(User $user, UploadedFile $file, bool $useAi = false): ResumeImport
{
    Livewire\Livewire::actingAs($user)
        ->test('pages::resumes.import')
        ->set('useAi', $useAi)
        ->set('file', $file)
        ->call('startImport')
        ->assertHasNoErrors();

    return ResumeImport::where('user_id', $user->id)->latest('id')->firstOrFail();
}

/**
 * @param  array<string, mixed>  $draft
 * @return array<string, mixed>|null
 */
function draftSection(array $draft, string $type): ?array
{
    foreach ($draft['sections'] as $section) {
        if ($section['type'] === $type) {
            return $section;
        }
    }

    return null;
}

/**
 * Token API pentru o companie (Faza 10). Tokenul e legat de companie, ca în Livewire-ul de tokenuri.
 *
 * @param  list<string>  $abilities
 */
function companyApiToken(User $user, Company $company, array $abilities = ['jobs:read', 'jobs:write']): string
{
    $created = $user->createToken('test', $abilities);
    $created->accessToken->forceFill(['company_id' => $company->id])->save();

    return $created->plainTextToken;
}

/**
 * @return array<string, string>
 */
function apiAuth(string $plainToken): array
{
    // Gărzile Auth țin utilizatorul între cereri din același test; îl resetăm ca fiecare cerere să fie independentă.
    app('auth')->forgetGuards();

    return ['Authorization' => 'Bearer '.$plainToken, 'Accept' => 'application/json'];
}
