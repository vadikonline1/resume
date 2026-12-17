<?php

namespace App\Ai;

use App\Enums\CandidateVerdict;
use App\Models\AiUsage;
use App\Models\JobApplication;
use App\Models\JobApplicationEvaluation;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Evaluează o candidatură cu AI-ul utilizatorului care cere evaluarea și salvează verdictul.
 * Recomandare, nu decizie: nicio candidatură nu se mută, respinge sau angajează din AI.
 */
class CandidateEvaluator
{
    public function __construct(
        private readonly AiAccessResolver $access,
        private readonly AiClient $client,
        private readonly CandidatePrompt $prompt,
    ) {}

    /**
     * @throws AiUnavailable
     * @throws AiRequestFailed
     */
    public function evaluate(JobApplication $application, User $actor): JobApplicationEvaluation
    {
        $access = $this->access->resolve($actor);
        $built = $this->prompt->build($application, $actor->locale ?? config('app.default_locale'));

        $result = $this->client->complete($access->credentials, $built['system'], $built['user'], CandidatePrompt::schema(), 1500);

        // Tokenii se contorizează chiar dacă răspunsul e inutilizabil: apelul s-a făcut.
        AiUsage::query()->create([
            'user_id' => $actor->id,
            'source' => $access->source->value,
            'purpose' => AiUsage::PURPOSE_EVALUATION,
            'provider' => $access->credentials->provider->value,
            'model' => $access->credentials->model,
            'input_tokens' => $result->inputTokens,
            'output_tokens' => $result->outputTokens,
        ]);

        $data = $this->parse($result->text);

        return JobApplicationEvaluation::query()->updateOrCreate(
            ['job_application_id' => $application->id],
            [
                'verdict' => $data['verdict'],
                'score' => $data['score'],
                'reason' => $data['reason'],
                'checks' => $data['checks'],
                'source' => $access->source->value,
                'model' => $access->credentials->model,
                'criteria_hash' => CandidatePrompt::criteriaHash($application->job),
                'evaluated_at' => now(),
            ],
        );
    }

    /**
     * Validează răspunsul modelului: enum-uri cunoscute, scor între 0 și 100, texte tăiate la lungimea din ecran.
     *
     * @return array{verdict: CandidateVerdict, score: int, reason: string, checks: list<array{criterion: string, status: string, note: string}>}
     *
     * @throws AiRequestFailed
     */
    private function parse(string $text): array
    {
        try {
            $data = json_decode($text, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new AiRequestFailed(__('The AI answer is not valid.'));
        }

        if (! is_array($data)) {
            throw new AiRequestFailed(__('The AI answer is not valid.'));
        }

        $verdict = CandidateVerdict::tryFrom((string) ($data['verdict'] ?? ''));
        if ($verdict === null) {
            throw new AiRequestFailed(__('The AI answer is not valid.'));
        }

        $checks = [];
        foreach (array_slice((array) ($data['checks'] ?? []), 0, 15) as $check) {
            if (! is_array($check)) {
                continue;
            }

            $status = (string) ($check['status'] ?? '');
            $checks[] = [
                'criterion' => Str::limit((string) ($check['criterion'] ?? ''), 80, ''),
                'status' => in_array($status, ['met', 'unmet', 'unknown'], true) ? $status : 'unknown',
                'note' => Str::limit((string) ($check['note'] ?? ''), 200, ''),
            ];
        }

        return [
            'verdict' => $verdict,
            'score' => max(0, min(100, (int) ($data['score'] ?? 0))),
            'reason' => Str::limit(trim((string) ($data['reason'] ?? '')), 600, ''),
            'checks' => $checks,
        ];
    }
}
