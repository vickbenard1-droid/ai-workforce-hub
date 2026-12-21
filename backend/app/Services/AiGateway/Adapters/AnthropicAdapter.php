<?php

namespace App\Services\AiGateway\Adapters;

use App\Services\AiGateway\Contracts\AiProviderInterface;
use App\Services\AiGateway\DTO\AiRequest;
use App\Services\AiGateway\DTO\AiResponse;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class AnthropicAdapter implements AiProviderInterface
{
    public function chat(AiRequest $request, string $apiKey, ?string $baseUrl = null): AiResponse
    {
        $start = microtime(true);
        $url = rtrim($baseUrl ?: 'https://api.anthropic.com/v1', '/') . '/messages';

        $payload = [
            'model' => $request->modelKey,
            'max_tokens' => $request->maxTokens,
            'messages' => $request->messages,
            'temperature' => $request->temperature,
        ];

        if ($request->systemPrompt) {
            $payload['system'] = $request->systemPrompt;
        }
        if (! empty($request->tools)) {
            $payload['tools'] = $request->tools;
        }

        $response = Http::withHeaders([
            'x-api-key' => $apiKey,
            'anthropic-version' => '2023-06-01',
        ])->timeout(60)->post($url, $payload);

        if ($response->failed()) {
            throw new RuntimeException('Provider [anthropic] error: ' . $response->body(), $response->status());
        }

        $data = $response->json();
        $contentBlocks = $data['content'] ?? [];
        $text = collect($contentBlocks)->where('type', 'text')->pluck('text')->implode("\n");
        $toolCalls = collect($contentBlocks)->where('type', 'tool_use')->values()->all();
        $usage = $data['usage'] ?? [];
        $promptTokens = (int) ($usage['input_tokens'] ?? 0);
        $completionTokens = (int) ($usage['output_tokens'] ?? 0);

        return new AiResponse(
            content: $text,
            providerSlug: 'anthropic',
            modelKey: $request->modelKey,
            promptTokens: $promptTokens,
            completionTokens: $completionTokens,
            totalTokens: $promptTokens + $completionTokens,
            toolCalls: $toolCalls,
            latencyMs: (int) ((microtime(true) - $start) * 1000),
            raw: $data,
        );
    }

    public function stream(AiRequest $request, string $apiKey, callable $onChunk, ?string $baseUrl = null): AiResponse
    {
        $response = $this->chat($request, $apiKey, $baseUrl);
        $onChunk($response->content);

        return $response;
    }

    public function healthCheck(string $apiKey, ?string $baseUrl = null): array
    {
        $url = rtrim($baseUrl ?: 'https://api.anthropic.com/v1', '/') . '/models';
        $start = microtime(true);
        $response = Http::withHeaders([
            'x-api-key' => $apiKey,
            'anthropic-version' => '2023-06-01',
        ])->timeout(10)->get($url);

        return [
            'healthy' => $response->successful(),
            'status_code' => $response->status(),
            'latency_ms' => (int) ((microtime(true) - $start) * 1000),
        ];
    }

    public function supportsTools(): bool
    {
        return true;
    }

    public function supportsStreaming(): bool
    {
        return true;
    }
}
