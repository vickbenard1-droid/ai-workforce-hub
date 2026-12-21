<?php

namespace App\Services\AiGateway\DTO;

class AiResponse
{
    public function __construct(
        public readonly string $content,
        public readonly string $providerSlug,
        public readonly string $modelKey,
        public readonly int $promptTokens = 0,
        public readonly int $completionTokens = 0,
        public readonly int $totalTokens = 0,
        public readonly array $toolCalls = [],
        public readonly int $latencyMs = 0,
        public readonly bool $usedFallback = false,
        public readonly array $raw = [],
    ) {}
}
