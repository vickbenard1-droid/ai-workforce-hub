<?php

namespace App\Services\AiGateway;

use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\CreditTransaction;
use App\Models\CreditWallet;
use App\Models\ExecutionRecord;
use App\Models\ProviderCredential;
use App\Services\AiGateway\Adapters\AnthropicAdapter;
use App\Services\AiGateway\Adapters\GeminiAdapter;
use App\Services\AiGateway\Adapters\HermesAdapter;
use App\Services\AiGateway\Adapters\OpenAiAdapter;
use App\Services\AiGateway\Adapters\OpenAiCompatibleAdapter;
use App\Services\AiGateway\Contracts\AiProviderInterface;
use App\Services\AiGateway\DTO\AiRequest;
use App\Services\AiGateway\DTO\AiResponse;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class AiModelGateway
{
    public function __construct(private readonly PromptInjectionGuard $guard) {}

    public function resolveAdapter(string $driver, ?string $providerSlug = null, ?string $baseUrl = null): AiProviderInterface
    {
        return match ($driver) {
            'openai' => new OpenAiAdapter($providerSlug ?? 'openai', $baseUrl),
            'openai_compatible' => new OpenAiCompatibleAdapter($providerSlug ?? 'openai_compatible', $baseUrl),
            'anthropic' => new AnthropicAdapter(),
            'gemini' => new GeminiAdapter(),
            'hermes' => new HermesAdapter(),
            default => throw new RuntimeException("Unsupported AI provider driver [{$driver}]."),
        };
    }

    public function resolveCredential(AiProvider $provider, ?int $tenantId = null): ?ProviderCredential
    {
        if ($tenantId !== null) {
            $byok = ProviderCredential::where('tenant_id', $tenantId)
                ->where('ai_provider_id', $provider->id)
                ->where('mode', 'byok')
                ->where('is_active', true)
                ->first();

            if ($byok) {
                return $byok;
            }
        }

        return ProviderCredential::whereNull('tenant_id')
            ->where('ai_provider_id', $provider->id)
            ->where('mode', 'platform')
            ->where('is_active', true)
            ->first();
    }

    public function execute(
        AiModel $model,
        AiRequest $request,
        int $tenantId,
        ?int $userId = null,
        ?int $agentId = null,
        ?int $taskId = null,
        ?callable $onChunk = null,
        ?string $idempotencyKey = null
    ): AiResponse {
        foreach ($request->messages as $msg) {
            if (($msg['role'] ?? '') === 'user') {
                $check = $this->guard->inspect((string) ($msg['content'] ?? ''));
                if (! $check['safe']) {
                    throw new RuntimeException('Input blocked by prompt-injection security policy.');
                }
            }
        }

        $model->loadMissing('provider');
        $candidates = collect([$model]);

        $fallbacks = AiModel::with('provider')
            ->where('is_active', true)
            ->where('id', '!=', $model->id)
            ->whereHas('provider', fn ($q) => $q->where('is_platform_enabled', true)->where('status', 'active'))
            ->get()
            ->sortBy(fn (AiModel $m) => $m->provider->priority ?? 999);

        $candidates = $candidates->merge($fallbacks);

        $lastException = null;
        $attemptIndex = 0;

        foreach ($candidates as $candidateModel) {
            $provider = $candidateModel->provider;
            if (! $provider || ! $provider->is_platform_enabled || $provider->status === 'offline') {
                continue;
            }

            $credential = $this->resolveCredential($provider, $tenantId);
            if (! $credential) {
                continue;
            }

            // Pre-flight credit check for platform-managed credentials
            if ($credential->mode === 'platform') {
                $wallet = CreditWallet::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->first();
                if ($wallet && $wallet->balance <= 0) {
                    throw new RuntimeException('Insufficient workspace credits to execute AI request.');
                }
            }

            try {
                $adapter = $this->resolveAdapter($provider->driver, $provider->slug, $provider->base_url);
                $shouldStream = ($request->stream || $onChunk !== null) && $adapter->supportsStreaming();

                $providerRequest = new AiRequest(
                    modelKey: $candidateModel->model_key,
                    messages: $request->messages,
                    systemPrompt: $request->systemPrompt,
                    tools: $adapter->supportsTools() ? $request->tools : [],
                    temperature: $request->temperature,
                    maxTokens: $request->maxTokens,
                    stream: $shouldStream,
                    metadata: $request->metadata,
                );

                $response = $shouldStream && $onChunk !== null
                    ? $adapter->stream($providerRequest, $credential->encrypted_api_key, $onChunk, $provider->base_url)
                    : $adapter->chat($providerRequest, $credential->encrypted_api_key, $provider->base_url);

                $usedFallback = $attemptIndex > 0;

                $credential->update(['last_used_at' => now()]);
                $this->recordUsage(
                    $tenantId,
                    $userId,
                    $agentId,
                    $taskId,
                    $provider,
                    $candidateModel,
                    $response,
                    $usedFallback,
                    $idempotencyKey
                );

                return new AiResponse(
                    content: $response->content,
                    providerSlug: $response->providerSlug,
                    modelKey: $response->modelKey,
                    promptTokens: $response->promptTokens,
                    completionTokens: $response->completionTokens,
                    totalTokens: $response->totalTokens,
                    toolCalls: $response->toolCalls,
                    latencyMs: $response->latencyMs,
                    usedFallback: $usedFallback,
                    raw: $response->raw,
                );
            } catch (Throwable $e) {
                // Sanitize any accidental key leakage in error messages
                $safeMessage = str_replace($credential->encrypted_api_key, '[REDACTED]', $e->getMessage());
                $lastException = new RuntimeException($safeMessage, (int) $e->getCode(), $e);
                $attemptIndex++;
            }
        }

        ExecutionRecord::create([
            'tenant_id' => $tenantId,
            'task_id' => $taskId,
            'agent_id' => $agentId,
            'user_id' => $userId,
            'ai_provider_id' => $model->ai_provider_id,
            'ai_model_id' => $model->id,
            'status' => 'failed',
            'error_message' => $lastException?->getMessage() ?? 'No active AI provider credentials configured.',
        ]);

        throw new RuntimeException(
            $lastException?->getMessage() ?? 'No active AI provider credentials configured for this workspace or platform.',
            0,
            $lastException
        );
    }

    private function recordUsage(
        int $tenantId,
        ?int $userId,
        ?int $agentId,
        ?int $taskId,
        AiProvider $provider,
        AiModel $model,
        AiResponse $response,
        bool $usedFallback,
        ?string $idempotencyKey = null
    ): void {
        $creditsUsed = max(1, (int) ceil(($response->totalTokens / 1000) * max(1, $model->credits_per_1k_tokens)));
        $estimatedCost = (($response->promptTokens / 1000) * (float) $model->input_cost_per_1k)
            + (($response->completionTokens / 1000) * (float) $model->output_cost_per_1k);

        DB::transaction(function () use ($tenantId, $userId, $agentId, $taskId, $provider, $model, $response, $usedFallback, $creditsUsed, $estimatedCost, $idempotencyKey) {
            // Prevent duplicate deduction if idempotency_key was already processed
            if ($idempotencyKey !== null && CreditTransaction::withoutGlobalScope('tenant')->where('idempotency_key', $idempotencyKey)->exists()) {
                return;
            }

            $record = ExecutionRecord::create([
                'idempotency_key' => $idempotencyKey,
                'tenant_id' => $tenantId,
                'task_id' => $taskId,
                'agent_id' => $agentId,
                'user_id' => $userId,
                'ai_provider_id' => $provider->id,
                'ai_model_id' => $model->id,
                'status' => 'succeeded',
                'prompt_tokens' => $response->promptTokens,
                'completion_tokens' => $response->completionTokens,
                'total_tokens' => $response->totalTokens,
                'credits_used' => $creditsUsed,
                'estimated_cost' => $estimatedCost,
                'latency_ms' => $response->latencyMs,
                'used_fallback' => $usedFallback,
            ]);

            $wallet = CreditWallet::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->lockForUpdate()->first();
            if ($wallet) {
                $wallet->balance -= $creditsUsed;
                $wallet->lifetime_debited += $creditsUsed;
                $wallet->save();

                CreditTransaction::create([
                    'tenant_id' => $tenantId,
                    'credit_wallet_id' => $wallet->id,
                    'user_id' => $userId,
                    'type' => 'usage',
                    'amount' => -$creditsUsed,
                    'balance_after' => $wallet->balance,
                    'reference_type' => 'ExecutionRecord',
                    'reference_id' => $record->id,
                    'idempotency_key' => $idempotencyKey,
                    'description' => "AI usage via {$provider->name} ({$model->display_name})",
                ]);
            }
        });
    }
}
