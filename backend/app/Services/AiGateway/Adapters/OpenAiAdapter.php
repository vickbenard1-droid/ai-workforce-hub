<?php

namespace App\Services\AiGateway\Adapters;

use App\Services\AiGateway\Contracts\AiProviderInterface;
use App\Services\AiGateway\DTO\AiRequest;
use App\Services\AiGateway\DTO\AiResponse;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class OpenAiAdapter implements AiProviderInterface
{
    protected string $providerSlug = 'openai';
    protected string $defaultBaseUrl = 'https://api.openai.com/v1';

    public function __construct(?string $providerSlug = null, ?string $defaultBaseUrl = null)
    {
        if ($providerSlug) {
            $this->providerSlug = $providerSlug;
        }
        if ($defaultBaseUrl) {
            $this->defaultBaseUrl = $defaultBaseUrl;
        }
    }

    public function chat(AiRequest $request, string $apiKey, ?string $baseUrl = null): AiResponse
    {
        $start = microtime(true);
        $url = rtrim($baseUrl ?: $this->defaultBaseUrl, '/') . '/chat/completions';

        $payload = $this->buildPayload($request, false);

        $response = Http::withToken($apiKey)
            ->timeout(60)
            ->post($url, $payload);

        if ($response->failed()) {
            throw new RuntimeException("Provider [{$this->providerSlug}] error ({$response->status()}): " . $response->body(), $response->status());
        }

        $data = $response->json();
        $message = $data['choices'][0]['message'] ?? [];
        $usage = $data['usage'] ?? [];

        return new AiResponse(
            content: (string) ($message['content'] ?? ''),
            providerSlug: $this->providerSlug,
            modelKey: $request->modelKey,
            promptTokens: (int) ($usage['prompt_tokens'] ?? 0),
            completionTokens: (int) ($usage['completion_tokens'] ?? 0),
            totalTokens: (int) ($usage['total_tokens'] ?? 0),
            toolCalls: $message['tool_calls'] ?? [],
            latencyMs: (int) ((microtime(true) - $start) * 1000),
            raw: $data,
        );
    }

    public function stream(AiRequest $request, string $apiKey, callable $onChunk, ?string $baseUrl = null): AiResponse
    {
        $start = microtime(true);
        $url = rtrim($baseUrl ?: $this->defaultBaseUrl, '/') . '/chat/completions';

        $payload = $this->buildPayload($request, true);
        $payload['stream_options'] = ['include_usage' => true];

        $response = Http::withToken($apiKey)
            ->withHeaders(['Accept' => 'text/event-stream'])
            ->timeout(90)
            ->post($url, $payload);

        if ($response->failed()) {
            throw new RuntimeException("Provider [{$this->providerSlug}] stream error ({$response->status()}): " . $response->body(), $response->status());
        }

        $body = $response->body();
        $fullContent = '';
        $promptTokens = 0;
        $completionTokens = 0;
        $totalTokens = 0;
        $toolCalls = [];

        foreach (preg_split("/\r\n|\n|\r/", $body) as $line) {
            $line = trim($line);
            if (! str_starts_with($line, 'data:')) {
                continue;
            }
            $jsonStr = trim(substr($line, 5));
            if ($jsonStr === '' || $jsonStr === '[DONE]') {
                continue;
            }

            $event = json_decode($jsonStr, true);
            if (! is_array($event)) {
                continue;
            }

            $delta = $event['choices'][0]['delta'] ?? [];
            if (! empty($delta['content'])) {
                $fullContent .= $delta['content'];
                $onChunk($delta['content']);
            }
            if (! empty($delta['tool_calls'])) {
                $toolCalls = array_merge($toolCalls, $delta['tool_calls']);
            }
            if (! empty($event['usage'])) {
                $promptTokens = (int) ($event['usage']['prompt_tokens'] ?? $promptTokens);
                $completionTokens = (int) ($event['usage']['completion_tokens'] ?? $completionTokens);
                $totalTokens = (int) ($event['usage']['total_tokens'] ?? ($promptTokens + $completionTokens));
            }
        }

        return new AiResponse(
            content: $fullContent,
            providerSlug: $this->providerSlug,
            modelKey: $request->modelKey,
            promptTokens: $promptTokens,
            completionTokens: $completionTokens,
            totalTokens: $totalTokens,
            toolCalls: $toolCalls,
            latencyMs: (int) ((microtime(true) - $start) * 1000),
        );
    }

    public function healthCheck(string $apiKey, ?string $baseUrl = null): array
    {
        $url = rtrim($baseUrl ?: $this->defaultBaseUrl, '/') . '/models';
        $start = microtime(true);
        $response = Http::withToken($apiKey)->timeout(10)->get($url);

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

    protected function buildPayload(AiRequest $request, bool $stream): array
    {
        $messages = $request->messages;
        if ($request->systemPrompt) {
            array_unshift($messages, ['role' => 'system', 'content' => $request->systemPrompt]);
        }

        $payload = [
            'model' => $request->modelKey,
            'messages' => $messages,
            'temperature' => $request->temperature,
            'max_tokens' => $request->maxTokens,
            'stream' => $stream,
        ];

        if (! empty($request->tools)) {
            $payload['tools'] = $request->tools;
        }

        return $payload;
    }
}
