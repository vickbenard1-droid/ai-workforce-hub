<?php

namespace App\Services\Workflow;

use App\Models\Agent;
use App\Models\Tenant;
use App\Models\Workflow;
use App\Models\WorkflowExecution;
use App\Services\AgentEngine\AgentApprovalService;
use App\Services\AuditLogger;
use RuntimeException;

class WorkflowEngineService
{
    public const MAX_WORKFLOW_STEPS = 25;

    public function __construct(
        private readonly ConditionEvaluator $conditionEvaluator,
        private readonly AgentApprovalService $approvalService,
        private readonly AuditLogger $audit
    ) {}

    public function validate(Workflow $workflow): array
    {
        $def = $workflow->definition ?? [];
        $nodes = $def['nodes'] ?? [];
        $edges = $def['edges'] ?? [];
        $errors = [];

        if (empty($nodes)) {
            $errors[] = 'Workflow must contain at least one node.';
        }
        if (count($nodes) > self::MAX_WORKFLOW_STEPS) {
            $errors[] = 'Workflow exceeds maximum step limit (' . self::MAX_WORKFLOW_STEPS . ').';
        }

        // Detect simple cycles via DFS
        $adj = [];
        foreach ($edges as $edge) {
            $adj[$edge['source'] ?? ''][] = $edge['target'] ?? '';
        }

        $visited = [];
        $inStack = [];
        $hasCycle = false;

        $dfs = function (string $nodeId) use (&$dfs, &$adj, &$visited, &$inStack, &$hasCycle) {
            $visited[$nodeId] = true;
            $inStack[$nodeId] = true;
            foreach ($adj[$nodeId] ?? [] as $neighbor) {
                if (! ($visited[$neighbor] ?? false)) {
                    $dfs($neighbor);
                } elseif ($inStack[$neighbor] ?? false) {
                    $hasCycle = true;
                }
            }
            $inStack[$nodeId] = false;
        };

        foreach ($nodes as $n) {
            $id = (string) ($n['id'] ?? '');
            if ($id !== '' && ! ($visited[$id] ?? false)) {
                $dfs($id);
            }
        }

        if ($hasCycle) {
            $errors[] = 'Workflow graph contains a cycle (loop protection triggered).';
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors,
            'node_count' => count($nodes),
            'edge_count' => count($edges),
        ];
    }

    public function verifyWebhookSignature(string $payload, string $signature, string $secret): bool
    {
        $computed = hash_hmac('sha256', $payload, $secret);
        return hash_equals($computed, $signature);
    }

    public function execute(
        Tenant $tenant,
        Workflow $workflow,
        array $inputPayload = [],
        string $triggerType = 'manual',
        ?int $userId = null,
        ?string $idempotencyKey = null
    ): WorkflowExecution {
        if ($workflow->tenant_id !== $tenant->id) {
            throw new RuntimeException('Forbidden: Cross-tenant workflow execution blocked.');
        }

        if ($idempotencyKey) {
            $existing = WorkflowExecution::withoutGlobalScope('tenant')
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existing) {
                return $existing;
            }
        }

        $validation = $this->validate($workflow);
        if (! $validation['valid']) {
            throw new RuntimeException('Workflow validation failed: ' . implode(' ', $validation['errors']));
        }

        $execution = WorkflowExecution::create([
            'idempotency_key' => $idempotencyKey,
            'tenant_id' => $tenant->id,
            'workflow_id' => $workflow->id,
            'triggered_by_user_id' => $userId,
            'trigger_type' => $triggerType,
            'status' => 'running',
            'input_payload' => $inputPayload,
            'context_state' => $inputPayload,
            'step_logs' => [],
            'started_at' => now(),
        ]);

        $nodes = $workflow->definition['nodes'] ?? [];
        $logs = [];
        $context = $inputPayload;

        foreach ($nodes as $node) {
            $nodeId = $node['id'] ?? 'node';
            $type = $node['type'] ?? 'action';
            $config = $node['config'] ?? [];

            if ($type === 'condition') {
                $passed = $this->conditionEvaluator->evaluateGroup($config, $context);
                $logs[] = ['node_id' => $nodeId, 'type' => 'condition', 'passed' => $passed];
                if (! $passed) {
                    $execution->update([
                        'status' => 'completed',
                        'step_logs' => $logs,
                        'context_state' => $context,
                        'completed_at' => now(),
                    ]);
                    return $execution->fresh();
                }
            } elseif ($type === 'approval') {
                $agent = Agent::where('is_platform_agent', true)->first()
                    ?? Agent::where('tenant_id', $tenant->id)->first();
                if ($agent) {
                    $approval = $this->approvalService->requestApproval(
                        tenant: $tenant,
                        agent: $agent,
                        actionSummary: $config['summary'] ?? "Approve workflow [{$workflow->name}] step [{$nodeId}]",
                        proposedPayload: ['workflow_execution_id' => $execution->id, 'node_id' => $nodeId],
                        requestedByUserId: $userId
                    );
                    $logs[] = ['node_id' => $nodeId, 'type' => 'approval', 'approval_request_id' => $approval->id];
                }
                $execution->update([
                    'status' => 'awaiting_approval',
                    'step_logs' => $logs,
                    'context_state' => $context,
                ]);
                return $execution->fresh();
            } else {
                $logs[] = [
                    'node_id' => $nodeId,
                    'type' => $type,
                    'action' => $config['action'] ?? $node['label'] ?? 'executed',
                    'status' => 'completed',
                ];
            }
        }

        $execution->update([
            'status' => 'completed',
            'step_logs' => $logs,
            'context_state' => $context,
            'completed_at' => now(),
        ]);

        $this->audit->log('workflow.executed', 'WorkflowExecution', $execution->id, [
            'workflow_id' => $workflow->id,
            'status' => 'completed',
        ], $tenant->id, $userId);

        return $execution->fresh();
    }

    public function cancel(WorkflowExecution $execution): WorkflowExecution
    {
        $execution->update(['status' => 'cancelled', 'completed_at' => now()]);
        return $execution->fresh();
    }
}
