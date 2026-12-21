<?php

namespace App\Services\AiGateway\Adapters;

use App\Services\AiGateway\Contracts\AiProviderInterface;
use App\Services\AiGateway\DTO\AiRequest;
use App\Services\AiGateway\DTO\AiResponse;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GeminiAdapter implements AiProviderInterface
{
    public function chat(AiRequest $request, string $apiKey, ?string $baseUrl = null): AiResponse
    {
        $start = microtime(true);
        $base = rtrim($baseUrl ?: 'https://generativelanguage.googleapis.com/v1beta', '/');
        $url = "{$base}/models/{$request->modelKey}:generateContent?key={$apiKey}";

        $contents = array_map(fn (array $m) => [
            'role' => $m['role'] === 'assistant' ? 'model' : 'user',
            'parts' => [['text' => (string) ($m['content'] ?? '')]],
        ], $request->messages);

        $payload = [
            'contents' => $contents,
            'generationConfig' => [
                'temperature' => $request->temperature,
                'maxOutputTokens' => $request->maxTokens,
            ],
        ];

        if ($request->systemPrompt) {
            $payload['systemInstruction'] = ['parts' => [['text' => $request->systemPrompt]]];
        }

        $response = Http::timeout(60)->post($url, $payload);

        if ($response->failed()) {
            throw new RuntimeException('Provider [gemini] error: ' . $response->body(), $response->status());
        }

        $data = $response->json();
        $text = $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
        $usage = $data['usageMetadata'] ?? [];
        $promptTokens = (int) ($usage['promptTokenCount'] ?? 0);
        $completionTokens = (int) ($usage['candidatesTokenCount'] ?? 0);

        return new AiResponse(
            content: (string) $text,
            providerSlug: 'gemini',
            modelKey: $request->modelKey,
            promptTokens: $promptTokens,
            completionTokens: $completionTokens,
            totalTokens: (int) ($usage['totalTokenCount'] ?? ($promptTokens + $completionTokens)),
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
        $base = rtrim($baseUrl ?: 'https://generativelanguage.googleapis.com/v1beta', '/');
        $start = microtime(true);
        $response = Http::timeout(10)->get("{$base}/models?key={$apiKey}");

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
