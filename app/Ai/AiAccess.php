<?php

namespace App\Ai;

/**
 * Accesul rezolvat pentru un utilizator: ce cheie se folosește și, la agentul platformei, câte evaluări mai are în lună.
 */
final readonly class AiAccess
{
    public function __construct(
        public AiSource $source,
        public AiCredentials $credentials,
        public ?int $remaining,
    ) {}
}
