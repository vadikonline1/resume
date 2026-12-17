<?php

namespace App\Ai;

use App\Enums\AiProvider;
use App\Models\AiSetting;
use App\Models\AiUsage;
use App\Models\User;

/**
 * Decide ce AI se folosește pentru un utilizator: întâi consimțământul, apoi cheia proprie, apoi agentul platformei.
 *
 * @throws AiUnavailable
 */
class AiAccessResolver
{
    public function resolve(User $user): AiAccess
    {
        $setting = AiSetting::query()->where('user_id', $user->id)->first();

        if ($setting === null || $setting->consent_at === null) {
            throw new AiUnavailable(AiUnavailable::NO_CONSENT);
        }

        if ($setting->hasOwnKey()) {
            return new AiAccess(
                AiSource::Own,
                new AiCredentials($setting->provider, (string) $setting->api_key, $setting->model ?: $setting->provider->defaultModel()),
                null,
            );
        }

        $platform = (array) config('ai.platform');
        $provider = AiProvider::tryFrom((string) ($platform['provider'] ?? ''));

        if ($provider === null || blank($platform['key'] ?? null)) {
            throw new AiUnavailable(AiUnavailable::NO_PROVIDER);
        }

        $remaining = max(0, (int) $platform['monthly_limit'] - AiUsage::platformEvaluationsThisMonth($user));
        if ($remaining === 0) {
            throw new AiUnavailable(AiUnavailable::QUOTA);
        }

        return new AiAccess(
            AiSource::Platform,
            new AiCredentials($provider, (string) $platform['key'], (string) $platform['model'], $platform['base_url'] ?? null),
            $remaining,
        );
    }
}
