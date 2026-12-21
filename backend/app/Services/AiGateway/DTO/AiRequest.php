<?php

namespace App\Services\AiGateway\DTO;

class AiRequest
{
    public function __construct(
        public readonly string $modelKey,
        public readonly array $messages,
        public readonly ?string $systemPrompt = null,
        public readonly array $tools = [],
        public readonly float $temperature = 0.7,
        public readonly int $maxTokens = 2048,
        public readonly bool $stream = false,
        public readonly array $metadata = [],
    ) {}
}
