<?php

namespace App\Services\AgentEngine;

use App\Models\Agent;
use App\Models\ExecutionEvent;
use App\Models\Task;
use App\Models\Tenant;
use App\Services\AiGateway\AiModelGateway;
use App\Services\AiGateway\DTO\AiRequest;
use App\Services\AiGateway\ModelRouter;
use Illuminate\Support\Str;
use Throwable;

class AgentRuntimeService
{
    public const STATES = [
        'pending',
        'planning',
        'running',
        'waiting_for_tool',
        'awaiting_approval',
        'completed',
        'failed',
        'cancelled',
    ];

    public function __construct(
        private readonly AgentContextBuilder $contextBuilder,
        private readonly AiModelGateway $gateway,
        private readonly ModelRouter $router,
        private readonly AgentToolRegistry $toolRegistry,
        private readonly ToolExecutionService $toolExecutor
    ) {}

    /**
     * Execute a bounded agent task or interactive prompt with full tool-call loop,
     * permission validation, approval enforcement, and execution event logging.
     */
    public function run(
        Agent $agent,
        Tenant $tenant,
        string $prompt,
        ?Task $task = null,
        ?int $userId = null,
        array $conversationHistory = [],
        ?callable $onChunk = null
    ): array {
        $limits = $agent->execution_limits ?? [];
        $maxSteps = min(10, max(1, (int) ($limits['max_steps'] ?? 5)));
        $maxTokens = (int) ($limits['max_tokens'] ?? 2048);
        $maxToolCalls = (int) ($limits['max_tool_calls'] ?? 5);

        $this->recordEvent($tenant->id, $task?->id, $agent->id, 'state_change', 'planning', ['prompt_preview' => substr($prompt, 0, 120)]);
        if ($task) {
            $task->update(['status' => 'running', 'started_at' => now()]);
        }

        $approvedTools = $this->toolRegistry->getOpenAiToolSchemasForAgent($agent);
        $context = $this->contextBuilder->build($agent, $tenant, $prompt, $task, $approvedTools);

        $model = $this->router->select([
            'agent' => $agent,
            'tenant' => $tenant,
            'required_capabilities' => ! empty($approvedTools) ? ['tools'] : [],
        ]);

        $messages = $conversationHistory;
        $messages[] = ['role' => 'user', 'content' => $prompt];

        $totalTokens = 0;
        $toolCallCount = 0;
        $toolResults = [];
        $finalContent = '';
        $state = 'running';

        try {
            for ($step = 1; $step <= $maxSteps; $step++) {
                $this->recordEvent($tenant->id, $task?->id, $agent->id, 'state_change', 'running', ['step' => $step]);

                $aiRequest = new AiRequest(
                    modelKey: $model->model_key,
                    messages: $messages,
                    systemPrompt: $context['system_prompt'],
                    tools: $approvedTools,
                    maxTokens: $maxTokens,
                    stream: $onChunk !== null,
                );

                $response = $this->gateway->execute(
                    model: $model,
                    request: $aiRequest,
                    tenantId: $tenant->id,
                    userId: $userId,
                    agentId: $agent->id,
                    taskId: $task?->id,
                    onChunk: $onChunk,
                    idempotencyKey: 'rt_' . ($task?->uuid ?? Str::uuid()) . "_s{$step}"
                );

                $totalTokens += $response->totalTokens;
                $finalContent = $response->content;

                // If no tool calls, execution is complete
                if (empty($response->toolCalls)) {
                    $state = 'completed';
                    break;
                }

                // Process tool calls within limits
                $this->recordEvent($tenant->id, $task?->id, $agent->id, 'state_change', 'waiting_for_tool', [
                    'tool_calls_count' => count($response->toolCalls),
                ]);

                foreach ($response->toolCalls as $call) {
                    if ($toolCallCount >= $maxToolCalls) {
                        throw new \RuntimeException("Agent exceeded maximum tool-call limit ({$maxToolCalls}).");
                    }
                    $toolCallCount++;

                    $toolKey = $call['function']['name'] ?? $call['name'] ?? '';
                    $rawArgs = $call['function']['arguments'] ?? $call['input'] ?? $call['args'] ?? [];
                    $args = is_string($rawArgs) ? (json_decode($rawArgs, true) ?? []) : (array) $rawArgs;

                    $execResult = $this->toolExecutor->execute(
                        tenant: $tenant,
                        agent: $agent,
                        toolKey: $toolKey,
                        input: $args,
                        task: $task,
                        userId: $userId
                    );

                    $toolResults[] = $execResult;

                    if (($execResult['status'] ?? '') === 'awaiting_approval') {
                        $state = 'awaiting_approval';
                        $this->recordEvent($tenant->id, $task?->id, $agent->id, 'approval_requested', 'awaiting_approval', $execResult);
                        if ($task) {
                            $task->update(['status' => 'awaiting_approval']);
                        }
                        break 2;
                    }

                    // Feed tool result back to model as untrusted data
                    $messages[] = ['role' => 'assistant', 'content' => $finalContent ?: "Invoked tool {$toolKey}"];
                    $messages[] = [
                        'role' => 'user',
                        'content' => "Tool [{$toolKey}] output:\n<untrusted_data>\n" . json_encode($execResult['output'] ?? $execResult) . "\n</untrusted_data>",
                    ];
                }
            }

            if ($state === 'completed' && $task) {
                $task->update([
                    'status' => 'completed',
                    'completed_at' => now(),
                    'output_payload' => ['content' => $finalContent, 'tool_results' => $toolResults, 'total_tokens' => $totalTokens],
                ]);
            }

            $this->recordEvent($tenant->id, $task?->id, $agent->id, $state, $state, [
                'total_tokens' => $totalTokens,
                'tool_calls' => $toolCallCount,
            ]);

            return [
                'state' => $state,
                'content' => $finalContent,
                'model' => $model->model_key,
                'provider' => $model->provider?->slug,
                'total_tokens' => $totalTokens,
                'tool_results' => $toolResults,
                'memory_used' => $context['memory_count'],
                'knowledge_used' => $context['knowledge_count'],
            ];
        } catch (Throwable $e) {
            if ($task) {
                $task->update(['status' => 'failed', 'error_message' => $e->getMessage()]);
            }
            $this->recordEvent($tenant->id, $task?->id, $agent->id, 'failed', 'failed', ['error' => $e->getMessage()]);
            throw $e;
        }
    }

    private function recordEvent(int $tenantId, ?int $taskId, int $agentId, string $type, string $state, array $payload = []): void
    {
        ExecutionEvent::create([
            'tenant_id' => $tenantId,
            'task_id' => $taskId,
            'agent_id' => $agentId,
            'event_type' => $type,
            'state' => $state,
            'payload' => $payload,
        ]);
    }
}
