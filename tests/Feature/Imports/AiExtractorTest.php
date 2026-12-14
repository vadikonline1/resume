<?php

use App\Enums\ResumeImportStatus;
use App\Imports\Extractors\AiExtractor;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local');
    Http::preventStrayRequests();
});

/**
 * Răspunsul JSON al AI-ului (același format pentru toți furnizorii).
 */
function aiDraftJson(): string
{
    return (string) json_encode([
        'personal' => ['first_name' => 'Ion', 'last_name' => 'Popescu', 'headline' => 'DevOps', 'email' => 'ion.popescu@example.com', 'phone' => '', 'address' => '', 'city' => '', 'country' => '', 'nationality' => '', 'birth_date' => '', 'links' => []],
        'sections' => [
            ['type' => 'experience', 'title' => '', 'items' => [
                ['title' => 'Inginer DevOps (AI)', 'subtitle' => 'Cloud Exemplu SRL', 'location' => '', 'description' => '', 'start' => '2022-03', 'end' => '', 'current' => true, 'url' => '', 'level' => '', 'cefr' => '', 'native' => false],
            ]],
            ['type' => 'not-a-type', 'title' => '', 'items' => [['title' => 'ignored']]],
        ],
    ]);
}

function configureAi(string $driver): void
{
    config([
        'resumes.import.ai.driver' => $driver,
        'resumes.import.ai.anthropic.key' => 'test-key',
        'resumes.import.ai.openai.key' => 'test-key',
        'resumes.import.ai.ollama.url' => 'http://ollama.test:11434',
    ]);
}

test('without AI configuration the built-in parser is used and nothing is sent', function () {
    config(['resumes.import.ai.driver' => null]);

    $import = uploadImport(User::factory()->create(), importFixture('generic-ro.pdf'), useAi: true);

    expect(AiExtractor::isConfigured())->toBeFalse()
        ->and($import->extractor)->toBe('heuristic')
        ->and($import->use_ai)->toBeFalse()
        ->and($import->status)->toBe(ResumeImportStatus::Review);
    Http::assertNothingSent();
});

test('with Anthropic configured the text is sent only after consent', function () {
    configureAi('anthropic');
    Http::fake(['api.anthropic.com/*' => Http::response([
        'stop_reason' => 'end_turn',
        'content' => [['type' => 'text', 'text' => aiDraftJson()]],
    ])]);

    // Fără bifa de consimțământ: parserul propriu, nicio cerere.
    $import = uploadImport(User::factory()->create(), importFixture('generic-ro.pdf'), useAi: false);
    expect($import->extractor)->toBe('heuristic');
    Http::assertNothingSent();

    // Cu bifa: textul merge la Anthropic, iar draftul vine din AI (normalizat).
    $import = uploadImport(User::factory()->create(), importFixture('generic-ro.pdf'), useAi: true);

    expect($import->extractor)->toBe('ai')
        ->and($import->status)->toBe(ResumeImportStatus::Review)
        ->and($import->detected_locale)->toBe('ro')
        ->and(draftSection($import->draft, 'experience')['items'][0]['title'])->toBe('Inginer DevOps (AI)')
        ->and(collect($import->draft['sections'])->pluck('type')->all())->toBe(['experience']);

    Http::assertSent(function (Request $request): bool {
        return $request->url() === 'https://api.anthropic.com/v1/messages'
            && $request->hasHeader('x-api-key', 'test-key')
            && $request->hasHeader('anthropic-version', '2026-10-21')
            && $request['model'] === 'claude-opus-5-5'
            && $request['output_config']['format']['type'] === 'json_schema'
            && str_contains($request['messages'][0]['content'], 'Ion Popescu');
    });
});

test('an AI server error falls back to the built-in parser', function () {
    configureAi('anthropic');
    Http::fake(['api.anthropic.com/*' => Http::response(['error' => ['type' => 'overloaded_error']], 529)]);

    $import = uploadImport(User::factory()->create(), importFixture('generic-ro.pdf'), useAi: true);

    expect($import->status)->toBe(ResumeImportStatus::Review)
        ->and($import->extractor)->toBe('heuristic')
        ->and($import->warnings)->toHaveCount(1)
        ->and(draftSection($import->draft, 'experience')['items'][0]['title'])->toBe('Inginer DevOps');
});

test('an AI timeout falls back to the built-in parser', function () {
    configureAi('openai');
    Http::fake(['api.openai.com/*' => Http::failedConnection('cURL error 28: Operation timed out')]);

    $import = uploadImport(User::factory()->create(), importFixture('generic-ru.pdf'), useAi: true);

    expect($import->status)->toBe(ResumeImportStatus::Review)
        ->and($import->extractor)->toBe('heuristic')
        ->and($import->warnings)->not->toBeEmpty()
        ->and($import->draft['personal']['first_name'])->toBe('Ольга');
});

test('invalid JSON or a refusal from the AI falls back to the built-in parser', function (array $body) {
    configureAi('anthropic');
    Http::fake(['api.anthropic.com/*' => Http::response($body)]);

    $import = uploadImport(User::factory()->create(), importFixture('generic-ro.pdf'), useAi: true);

    expect($import->extractor)->toBe('heuristic')
        ->and($import->status)->toBe(ResumeImportStatus::Review);
})->with([
    'invalid json' => [['stop_reason' => 'end_turn', 'content' => [['type' => 'text', 'text' => 'Sorry, here is the CV: {']]]],
    'refusal' => [['stop_reason' => 'refusal', 'content' => []]],
    'truncated' => [['stop_reason' => 'max_tokens', 'content' => [['type' => 'text', 'text' => '{"sections": [']]]],
]);

test('OpenAI and Ollama drivers send the documented request shapes', function () {
    configureAi('openai');
    Http::fake([
        'api.openai.com/*' => Http::response(['choices' => [['finish_reason' => 'stop', 'message' => ['content' => aiDraftJson()]]]]),
        'ollama.test:11434/*' => Http::response(['message' => ['content' => aiDraftJson()]]),
    ]);

    $import = uploadImport(User::factory()->create(), importFixture('generic-ro.pdf'), useAi: true);
    expect($import->extractor)->toBe('ai');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.openai.com/v1/chat/completions'
        && $request->hasHeader('Authorization', 'Bearer test-key')
        && $request['response_format']['json_schema']['strict'] === true);

    configureAi('ollama');
    $import = uploadImport(User::factory()->create(), importFixture('generic-ro.pdf'), useAi: true);
    expect($import->extractor)->toBe('ai');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'http://ollama.test:11434/api/chat'
        && $request['stream'] === false
        && is_array($request['format']));
});

test('archives and Europass PDFs never use the AI', function () {
    configureAi('anthropic');
    Http::fake();

    uploadImport(User::factory()->create(), importFixture('linkedin-export.zip'), useAi: true);
    uploadImport(User::factory()->create(), importFixture('europass.pdf'), useAi: true);

    Http::assertNothingSent();
});

test('the upload screen asks for consent only for external AI providers', function () {
    $user = User::factory()->create();

    config(['resumes.import.ai.driver' => null]);
    Livewire::actingAs($user)->test('pages::resumes.import')->assertDontSee('data-test="import-ai"', false);

    configureAi('anthropic');
    Livewire::actingAs($user)->test('pages::resumes.import')
        ->assertSet('useAi', false)
        ->assertSee('Anthropic (Claude)');

    configureAi('ollama');
    Livewire::actingAs($user)->test('pages::resumes.import')
        ->assertSet('useAi', true);
});
