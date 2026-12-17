<?php

namespace App\Ai;

use RuntimeException;

/**
 * AI-ul nu poate fi folosit acum. Motivul e cheia, iar mesajul e afișat utilizatorului în limba lui.
 */
final class AiUnavailable extends RuntimeException
{
    public const NO_CONSENT = 'no_consent';

    public const NO_PROVIDER = 'no_provider';

    public const QUOTA = 'quota';

    public function __construct(public readonly string $reason)
    {
        parent::__construct(match ($reason) {
            self::NO_CONSENT => __('Turn on AI in your AI settings and accept that CV text is sent to the AI provider.'),
            self::NO_PROVIDER => __('The platform AI is not available, and you have not connected your own AI key.'),
            self::QUOTA => __('You have used this month\'s platform AI evaluations. Connect your own key to continue.'),
            default => __('AI is not available.'),
        });
    }
}
