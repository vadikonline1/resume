<?php

namespace App\Ai;

use App\Models\AiSetting;
use App\Models\AiUsage;

/**
 * Testul de conexiune al cheii proprii: un apel mic, cu răspuns JSON, care se contorizează ca test.
 */
class AiConnectionTest
{
    public function __construct(private readonly AiClient $client) {}

    /**
     * @return array{ok: bool, message: string}
     */
    public function run(AiSetting $setting): array
    {
        $credentials = new AiCredentials($setting->provider, (string) $setting->api_key, $setting->model ?: $setting->provider->defaultModel());

        try {
            $result = $this->client->complete(
                $credentials,
                'Reply only with the JSON object {"ok": true}.',
                'ping',
                ['type' => 'object', 'properties' => ['ok' => ['type' => 'boolean']], 'required' => ['ok'], 'additionalProperties' => false],
                50,
            );
        } catch (AiRequestFailed $e) {
            $this->record($setting, false);

            return ['ok' => false, 'message' => $e->getMessage()];
        }

        AiUsage::query()->create([
            'user_id' => $setting->user_id,
            'source' => AiUsage::SOURCE_OWN,
            'purpose' => AiUsage::PURPOSE_TEST,
            'provider' => $credentials->provider->value,
            'model' => $credentials->model,
            'input_tokens' => $result->inputTokens,
            'output_tokens' => $result->outputTokens,
        ]);

        $decoded = json_decode($result->text, true);
        $ok = is_array($decoded) && ($decoded['ok'] ?? null) === true;
        $this->record($setting, $ok);

        return $ok
            ? ['ok' => true, 'message' => __('The connection works.')]
            : ['ok' => false, 'message' => __('The AI provider answered, but not in the expected format.')];
    }

    private function record(AiSetting $setting, bool $ok): void
    {
        $setting->forceFill(['last_tested_at' => now(), 'last_test_ok' => $ok])->save();
    }
}
