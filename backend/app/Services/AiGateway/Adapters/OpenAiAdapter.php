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

    public function chat(AiRequest $request, string $apiKey, ?string $baseUrl = null): AiResponse
    {
        $start = microtime(true);
        $url = rtrim($baseUrl ?: $this->defaultBaseUrl, '/') . '/chat/completions';

        $messages = $request->messages;
        if ($request->systemPrompt) {
            array_unshift($messages, ['role' => 'system', 'content' => $request->systemPrompt]);
        }

        $payload = [
            'model' => $request->modelKey,
            'messages' => $messages,
            'temperature' => $request->temperature,
            'max_tokens' => $request->maxTokens,
        ];

        if (! empty($request->tools)) {
            $payload['tools'] = $request->tools;
        }

        $response = Http::withToken($apiKey)
            ->timeout(60)
            ->post($url, $payload);

        if ($response->failed()) {
            throw new RuntimeException("Provider [{$this->providerSlug}] error: " . $response->body(), $response->status());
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
        $response = $this->chat($request, $apiKey, $baseUrl);
        $onChunk($response->content);

        return $response;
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
}
