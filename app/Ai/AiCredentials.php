<?php

namespace App\Ai;

use App\Enums\AiProvider;

final readonly class AiCredentials
{
    public string $baseUrl;

    public function __construct(
        public AiProvider $provider,
        public string $apiKey,
        public string $model,
        ?string $baseUrl = null,
    ) {
        $this->baseUrl = rtrim(filled($baseUrl) ? $baseUrl : $provider->defaultBaseUrl(), '/');
    }
}
