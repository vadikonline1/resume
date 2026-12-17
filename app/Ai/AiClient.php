<?php

namespace App\Ai;

use App\Enums\AiProvider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Apel unic către Anthropic sau OpenAI, cu răspuns JSON după o schemă (aceleași convenții ca AiExtractor din import).
 * Doar HTTP, fără SDK: funcționează și pe shared hosting și se testează cu Http::fake().
 */
class AiClient
{
    /**
     * @param  array<string, mixed>  $schema  schema JSON a răspunsului (toate câmpurile obligatorii)
     *
     * @throws AiRequestFailed
     */
    public function complete(AiCredentials $credentials, string $system, string $user, array $schema, int $maxTokens = 2000): AiResult
    {
        try {
            return match ($credentials->provider) {
                AiProvider::Anthropic => $this->anthropic($credentials, $system, $user, $schema, $maxTokens),
                AiProvider::OpenAi => $this->openai($credentials, $system, $user, $schema),
            };
        } catch (ConnectionException) {
            throw new AiRequestFailed(__('The AI provider did not answer in time.'));
        } catch (RequestException $e) {
            throw new AiRequestFailed(__('The AI provider returned an error (HTTP :status).', ['status' => $e->response->status()]));
        }
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    private function anthropic(AiCredentials $credentials, string $system, string $user, array $schema, int $maxTokens): AiResult
    {
        $response = $this->http()
            ->withHeaders(['x-api-key' => $credentials->apiKey, 'anthropic-version' => '2026-10-21'])
            ->post($credentials->baseUrl.'/v1/messages', [
                'model' => $credentials->model,
                'max_tokens' => $maxTokens,
                'system' => $system,
                'messages' => [['role' => 'user', 'content' => $user]],
                'output_config' => ['format' => ['type' => 'json_schema', 'schema' => $schema]],
            ])
            ->throw()
            ->json();

        if (! is_array($response) || ($response['stop_reason'] ?? '') !== 'end_turn') {
            throw new AiRequestFailed(__('The AI answer was cut short.'));
        }

        $text = null;
        foreach ($response['content'] ?? [] as $block) {
            if (($block['type'] ?? '') === 'text') {
                $text = (string) $block['text'];
                break;
            }
        }

        if ($text === null) {
            throw new AiRequestFailed(__('The AI answer has no text.'));
        }

        return new AiResult(
            $text,
            (int) ($response['usage']['input_tokens'] ?? 0),
            (int) ($response['usage']['output_tokens'] ?? 0),
        );
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    private function openai(AiCredentials $credentials, string $system, string $user, array $schema): AiResult
    {
        $response = $this->http()
            ->withToken($credentials->apiKey)
            ->post($credentials->baseUrl.'/chat/completions', [
                'model' => $credentials->model,
                'messages' => [
                    ['role' => 'system', 'content' => $system],
                    ['role' => 'user', 'content' => $user],
                ],
                'response_format' => [
                    'type' => 'json_schema',
                    'json_schema' => ['name' => 'ai_answer', 'strict' => true, 'schema' => $schema],
                ],
            ])
            ->throw()
            ->json();

        $content = $response['choices'][0]['message']['content'] ?? null;
        if (! is_string($content) || ($response['choices'][0]['finish_reason'] ?? 'stop') !== 'stop') {
            throw new AiRequestFailed(__('The AI answer was cut short.'));
        }

        return new AiResult(
            $content,
            (int) ($response['usage']['prompt_tokens'] ?? 0),
            (int) ($response['usage']['completion_tokens'] ?? 0),
        );
    }

    private function http(): PendingRequest
    {
        $timeout = max(5, (int) config('ai.timeout', 60));

        return Http::acceptJson()->asJson()->timeout($timeout)->connectTimeout(min(10, $timeout));
    }
}
