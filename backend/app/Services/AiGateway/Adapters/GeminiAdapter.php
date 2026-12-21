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

        $payload = $this->buildPayload($request);
        $response = Http::timeout(60)->post($url, $payload);

        if ($response->failed()) {
            throw new RuntimeException("Provider [gemini] error ({$response->status()}): " . $response->body(), $response->status());
        }

        $data = $response->json();
        $parts = $data['candidates'][0]['content']['parts'] ?? [];
        $text = collect($parts)->pluck('text')->filter()->implode("\n");
        $toolCalls = collect($parts)->pluck('functionCall')->filter()->values()->all();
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
            toolCalls: $toolCalls,
            latencyMs: (int) ((microtime(true) - $start) * 1000),
            raw: $data,
        );
    }

    public function stream(AiRequest $request, string $apiKey, callable $onChunk, ?string $baseUrl = null): AiResponse
    {
        $start = microtime(true);
        $base = rtrim($baseUrl ?: 'https://generativelanguage.googleapis.com/v1beta', '/');
        $url = "{$base}/models/{$request->modelKey}:streamGenerateContent?alt=sse&key={$apiKey}";

        $response = Http::withHeaders(['Accept' => 'text/event-stream'])
            ->timeout(90)
            ->post($url, $this->buildPayload($request));

        if ($response->failed()) {
            throw new RuntimeException("Provider [gemini] stream error ({$response->status()}): " . $response->body(), $response->status());
        }

        $fullContent = '';
        $promptTokens = 0;
        $completionTokens = 0;
        $totalTokens = 0;

        foreach (preg_split("/\r\n|\n|\r/", $response->body()) as $line) {
            $line = trim($line);
            if (! str_starts_with($line, 'data:')) {
                continue;
            }
            $event = json_decode(trim(substr($line, 5)), true);
            if (! is_array($event)) {
                continue;
            }

            $chunk = $event['candidates'][0]['content']['parts'][0]['text'] ?? '';
            if ($chunk !== '') {
                $fullContent .= $chunk;
                $onChunk($chunk);
            }
            if (! empty($event['usageMetadata'])) {
                $promptTokens = (int) ($event['usageMetadata']['promptTokenCount'] ?? $promptTokens);
                $completionTokens = (int) ($event['usageMetadata']['candidatesTokenCount'] ?? $completionTokens);
                $totalTokens = (int) ($event['usageMetadata']['totalTokenCount'] ?? ($promptTokens + $completionTokens));
            }
        }

        return new AiResponse(
            content: $fullContent,
            providerSlug: 'gemini',
            modelKey: $request->modelKey,
            promptTokens: $promptTokens,
            completionTokens: $completionTokens,
            totalTokens: $totalTokens,
            latencyMs: (int) ((microtime(true) - $start) * 1000),
        );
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

    private function buildPayload(AiRequest $request): array
    {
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

        if (! empty($request->tools)) {
            $declarations = array_map(function (array $t) {
                $fn = $t['function'] ?? $t;
                return [
                    'name' => $fn['name'] ?? 'tool',
                    'description' => $fn['description'] ?? '',
                    'parameters' => $fn['parameters'] ?? ['type' => 'object', 'properties' => (object) []],
                ];
            }, $request->tools);

            $payload['tools'] = [['functionDeclarations' => $declarations]];
        }

        return $payload;
    }
}
