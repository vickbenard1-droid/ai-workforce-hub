<?php

namespace App\Services\AiGateway\Contracts;

use App\Services\AiGateway\DTO\AiRequest;
use App\Services\AiGateway\DTO\AiResponse;

interface AiProviderInterface
{
    public function chat(AiRequest $request, string $apiKey, ?string $baseUrl = null): AiResponse;

    /**
     * @param callable(string $chunk): void $onChunk
     */
    public function stream(AiRequest $request, string $apiKey, callable $onChunk, ?string $baseUrl = null): AiResponse;

    public function healthCheck(string $apiKey, ?string $baseUrl = null): array;

    public function supportsTools(): bool;

    public function supportsStreaming(): bool;
}
