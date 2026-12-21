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

        $payload = $this->buildPayload($request, false);

        $response = Http::withHeaders([
            'x-api-key' => $apiKey,
            'anthropic-version' => '2023-06-01',
        ])->timeout(60)->post($url, $payload);

        if ($response->failed()) {
            throw new RuntimeException("Provider [anthropic] error ({$response->status()}): " . $response->body(), $response->status());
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
        $start = microtime(true);
        $url = rtrim($baseUrl ?: 'https://api.anthropic.com/v1', '/') . '/messages';

        $payload = $this->buildPayload($request, true);

        $response = Http::withHeaders([
            'x-api-key' => $apiKey,
            'anthropic-version' => '2023-06-01',
            'Accept' => 'text/event-stream',
        ])->timeout(90)->post($url, $payload);

        if ($response->failed()) {
            throw new RuntimeException("Provider [anthropic] stream error ({$response->status()}): " . $response->body(), $response->status());
        }

        $fullContent = '';
        $promptTokens = 0;
        $completionTokens = 0;

        foreach (preg_split("/\r\n|\n|\r/", $response->body()) as $line) {
            $line = trim($line);
            if (! str_starts_with($line, 'data:')) {
                continue;
            }
            $event = json_decode(trim(substr($line, 5)), true);
            if (! is_array($event)) {
                continue;
            }

            if (($event['type'] ?? '') === 'content_block_delta' && ($event['delta']['type'] ?? '') === 'text_delta') {
                $chunk = (string) ($event['delta']['text'] ?? '');
                $fullContent .= $chunk;
                $onChunk($chunk);
            } elseif (($event['type'] ?? '') === 'message_start') {
                $promptTokens = (int) ($event['message']['usage']['input_tokens'] ?? $promptTokens);
            } elseif (($event['type'] ?? '') === 'message_delta') {
                $completionTokens = (int) ($event['usage']['output_tokens'] ?? $completionTokens);
            }
        }

        return new AiResponse(
            content: $fullContent,
            providerSlug: 'anthropic',
            modelKey: $request->modelKey,
            promptTokens: $promptTokens,
            completionTokens: $completionTokens,
            totalTokens: $promptTokens + $completionTokens,
            latencyMs: (int) ((microtime(true) - $start) * 1000),
        );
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

    private function buildPayload(AiRequest $request, bool $stream): array
    {
        $payload = [
            'model' => $request->modelKey,
            'max_tokens' => $request->maxTokens,
            'messages' => $request->messages,
            'temperature' => $request->temperature,
            'stream' => $stream,
        ];

        if ($request->systemPrompt) {
            $payload['system'] = $request->systemPrompt;
        }
        if (! empty($request->tools)) {
            $payload['tools'] = $request->tools;
        }

        return $payload;
    }
}
