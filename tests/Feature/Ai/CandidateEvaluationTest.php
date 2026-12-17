<?php

use App\Ai\AiRequestFailed;
use App\Ai\AiUnavailable;
use App\Ai\CandidateEvaluator;
use App\Enums\ApplicationStatus;
use App\Enums\CandidateVerdict;
use App\Enums\ResumeSectionType;
use App\Jobs\EvaluateJobApplication;
use App\Models\AiSetting;
use App\Models\AiUsage;
use App\Models\Company;
use App\Models\JobApplication;
use App\Models\JobApplicationEvaluation;
use App\Models\JobPost;
use App\Models\Resume;
use App\Models\ResumePersonal;
use App\Models\User;
use Illuminate\Support\Facades\Http;

/** Răspuns Anthropic cu un JSON de evaluare, ca în API-ul real (stop_reason end_turn). */
function aiAnthropicAnswer(string $text): array
{
    return [
        'stop_reason' => 'end_turn',
        'content' => [['type' => 'text', 'text' => $text]],
        'usage' => ['input_tokens' => 1200, 'output_tokens' => 180],
    ];
}

function aiFitAnswer(): string
{
    return json_encode([
        'verdict' => 'fit',
        'score' => 85,
        'reason' => 'Are experiență directă în vânzări B2C și vorbește limba cerută.',
        'checks' => [
            ['criterion' => 'Experiență minimă: 2 ani', 'status' => 'met', 'note' => '3 ani în vânzări'],
            ['criterion' => 'Limbi: română', 'status' => 'met', 'note' => 'Română nativă'],
        ],
    ], JSON_UNESCAPED_UNICODE);
}

beforeEach(function () {
    Http::preventStrayRequests();
    config([
        'ai.platform.provider' => 'anthropic',
        'ai.platform.key' => 'platform-test-key',
        'ai.platform.model' => 'claude-haiku-5-5',
        'ai.platform.base_url' => null,
        'ai.platform.monthly_limit' => 2,
    ]);

    $this->owner = User::factory()->company()->create(['locale' => 'ro']);
    $this->company = Company::factory()->withOwner($this->owner)->verified()->create(['name' => 'Acme Labs']);
    $this->job = JobPost::factory()->for($this->company)->create([
        'title' => ['ro' => 'Specialist vânzări', 'en' => 'Sales specialist'],
        'ai_criteria' => ['min_years' => 2, 'languages' => ['română'], 'city' => 'Chișinău', 'schedule' => '', 'notes' => ''],
    ]);

    $this->candidate = User::factory()->create();
    $this->resume = Resume::factory()->published('public')->initialized()->create([
        'user_id' => $this->candidate->id,
        'title' => 'CV Ana',
        'default_locale' => 'ro',
    ]);

    $this->resume->personal()->updateOrCreate([], [
        'first_name' => 'Ana',
        'last_name' => 'Popescu',
        'headline' => ['ro' => 'Specialist vânzări'],
        'email' => 'ana.contact@example.test',
        'phone' => '+37360000001',
        'city' => 'Chișinău',
        'country' => 'Moldova',
    ]);

    $section = $this->resume->addSection(ResumeSectionType::Experience, null, 'ro');
    $section->items()->create([
        'title' => ['ro' => 'Vânzător B2C'],
        'subtitle' => ['ro' => 'Magazin de electronice'],
        'description' => ['ro' => "Vânzări directe către clienți.\nLucru în limba rusă."],
        'start_date' => '2021-01-01',
        'end_date' => '2023-12-01',
        'is_current' => false,
    ]);

    $this->application = JobApplication::query()->create([
        'job_post_id' => $this->job->id,
        'user_id' => $this->candidate->id,
        'resume_id' => $this->resume->id,
        'message' => 'Bună ziua, aplic pentru post.',
        'status' => ApplicationStatus::Pending,
    ]);
});

function aiConsent(User $user, ?string $key = null, string $provider = 'anthropic'): void
{
    AiSetting::query()->create([
        'user_id' => $user->id,
        'provider' => $key === null ? null : $provider,
        'model' => $key === null ? null : 'test-model',
        'api_key' => $key,
        'consent_at' => now(),
    ]);
}

test('platform AI saves the verdict and sends no contact details', function () {
    aiConsent($this->owner);
    Http::fake(['api.anthropic.com/*' => Http::response(aiAnthropicAnswer(aiFitAnswer()))]);

    $evaluation = app(CandidateEvaluator::class)->evaluate($this->application, $this->owner);

    expect($evaluation->verdict)->toBe(CandidateVerdict::Fit)
        ->and($evaluation->score)->toBe(85)
        ->and($evaluation->checks)->toHaveCount(2)
        ->and($evaluation->source)->toBe('platform')
        ->and(AiUsage::platformEvaluationsThisMonth($this->owner))->toBe(1);

    Http::assertSent(function ($request) {
        $body = json_encode($request->data(), JSON_UNESCAPED_UNICODE);

        return $request->hasHeader('x-api-key', 'platform-test-key')
            && str_contains($body, 'Vânzător B2C')
            && str_contains($body, 'Chișinău')
            && str_contains($body, 'Experiență minimă: 2 ani')
            && ! str_contains($body, 'ana.contact@example.test')
            && ! str_contains($body, '+37360000001')
            && ! str_contains($body, 'Popescu');
    });
});

test('own key is used and the platform limit is not touched', function () {
    aiConsent($this->owner, 'sk-own-key');
    Http::fake(['api.anthropic.com/*' => Http::response(aiAnthropicAnswer(aiFitAnswer()))]);

    $evaluation = app(CandidateEvaluator::class)->evaluate($this->application, $this->owner);

    expect($evaluation->source)->toBe('own')
        ->and(AiUsage::platformEvaluationsThisMonth($this->owner))->toBe(0)
        ->and(AiUsage::query()->where('source', 'own')->count())->toBe(1);

    Http::assertSent(fn ($request) => $request->hasHeader('x-api-key', 'sk-own-key'));
});

test('OpenAI own key returns the same verdict format', function () {
    aiConsent($this->owner, 'sk-openai-key', 'openai');
    Http::fake(['api.openai.com/*' => Http::response([
        'choices' => [['message' => ['content' => aiFitAnswer()], 'finish_reason' => 'stop']],
        'usage' => ['prompt_tokens' => 900, 'completion_tokens' => 120],
    ])]);

    $evaluation = app(CandidateEvaluator::class)->evaluate($this->application, $this->owner);

    expect($evaluation->verdict)->toBe(CandidateVerdict::Fit)
        ->and($evaluation->model)->toBe('test-model');

    Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer sk-openai-key'));
});

test('nothing is sent without consent', function () {
    AiSetting::query()->create(['user_id' => $this->owner->id, 'consent_at' => null]);

    try {
        app(CandidateEvaluator::class)->evaluate($this->application, $this->owner);
        $this->fail('Expected AiUnavailable.');
    } catch (AiUnavailable $e) {
        expect($e->reason)->toBe(AiUnavailable::NO_CONSENT);
    }

    Http::assertNothingSent();
});

test('the platform limit stops evaluations for the month', function () {
    aiConsent($this->owner);
    AiUsage::query()->create(['user_id' => $this->owner->id, 'source' => 'platform', 'purpose' => 'evaluation', 'provider' => 'anthropic', 'model' => 'x', 'input_tokens' => 1, 'output_tokens' => 1]);
    AiUsage::query()->create(['user_id' => $this->owner->id, 'source' => 'platform', 'purpose' => 'evaluation', 'provider' => 'anthropic', 'model' => 'x', 'input_tokens' => 1, 'output_tokens' => 1]);

    try {
        app(CandidateEvaluator::class)->evaluate($this->application, $this->owner);
        $this->fail('Expected AiUnavailable.');
    } catch (AiUnavailable $e) {
        expect($e->reason)->toBe(AiUnavailable::QUOTA);
    }

    Http::assertNothingSent();
});

test('without a platform key and without an own key AI is not available', function () {
    config(['ai.platform.key' => null]);
    aiConsent($this->owner);

    expect(fn () => app(CandidateEvaluator::class)->evaluate($this->application, $this->owner))
        ->toThrow(AiUnavailable::class);

    Http::assertNothingSent();
});

test('an answer that is not valid JSON saves no verdict but still counts the call', function () {
    aiConsent($this->owner);
    Http::fake(['api.anthropic.com/*' => Http::response(aiAnthropicAnswer('nu sunt JSON'))]);

    expect(fn () => app(CandidateEvaluator::class)->evaluate($this->application, $this->owner))
        ->toThrow(AiRequestFailed::class);

    expect(JobApplicationEvaluation::query()->count())->toBe(0)
        ->and(AiUsage::platformEvaluationsThisMonth($this->owner))->toBe(1);
});

test('a provider error is reported without the request content', function () {
    aiConsent($this->owner, 'sk-own-key');
    Http::fake(['api.anthropic.com/*' => Http::response(['error' => ['message' => 'overloaded']], 529)]);

    try {
        app(CandidateEvaluator::class)->evaluate($this->application, $this->owner);
        $this->fail('Expected AiRequestFailed.');
    } catch (AiRequestFailed $e) {
        expect($e->getMessage())->toContain('529')
            ->and($e->getMessage())->not->toContain('Chișinău');
    }
});

test('the queued job skips quietly when AI is no longer available', function () {
    AiSetting::query()->create(['user_id' => $this->owner->id, 'consent_at' => null]);

    EvaluateJobApplication::dispatchSync($this->application->id, $this->owner->id);

    expect(JobApplicationEvaluation::query()->count())->toBe(0);
    Http::assertNothingSent();
});

test('a second evaluation replaces the first one', function () {
    aiConsent($this->owner);
    Http::fake(['api.anthropic.com/*' => Http::response(aiAnthropicAnswer(json_encode([
        'verdict' => 'mismatch', 'score' => 20, 'reason' => 'Nu are experiența cerută.', 'checks' => [],
    ])))]);

    app(CandidateEvaluator::class)->evaluate($this->application, $this->owner);
    Http::fake(['api.anthropic.com/*' => Http::response(aiAnthropicAnswer(aiFitAnswer()))]);
    app(CandidateEvaluator::class)->evaluate($this->application, $this->owner);

    expect(JobApplicationEvaluation::query()->count())->toBe(1)
        ->and(JobApplicationEvaluation::query()->first()->verdict)->toBe(CandidateVerdict::Fit);
});
