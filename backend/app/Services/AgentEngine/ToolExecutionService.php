<?php

namespace App\Services\AgentEngine;

use App\Models\Agent;
use App\Models\Task;
use App\Models\Tenant;
use App\Models\ToolExecution;
use App\Services\AuditLogger;
use RuntimeException;

class ToolExecutionService
{
    public function __construct(
        private readonly AgentToolRegistry $registry,
        private readonly AgentApprovalService $approvalService,
        private readonly AuditLogger $audit
    ) {}

    public function execute(
        Tenant $tenant,
        Agent $agent,
        string $toolKey,
        array $input = [],
        ?Task $task = null,
        ?int $userId = null,
        bool $preApproved = false,
        ?string $idempotencyKey = null
    ): array {
        $start = microtime(true);

        // 1. Duplicate-action prevention via idempotency key
        if ($idempotencyKey) {
            $existing = ToolExecution::withoutGlobalScope('tenant')
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existing) {
                return [
                    'status' => $existing->status,
                    'execution_id' => $existing->id,
                    'output' => $existing->output_payload,
                    'duplicate_prevented' => true,
                ];
            }
        }

        // 2. Verify tool exists and is enabled
        $toolDef = $this->registry->find($toolKey);
        if (! $toolDef) {
            throw new RuntimeException("Tool [{$toolKey}] is not registered or is disabled.");
        }

        // 3. Verify tool is assigned to this agent
        $agentTool = $agent->tools()->where('tool_key', $toolKey)->where('is_enabled', true)->first();
        if (! $agentTool) {
            throw new RuntimeException("Forbidden: Tool [{$toolKey}] is not assigned to agent [{$agent->name}].");
        }

        // 4. Verify agent belongs to this tenant (or is platform agent)
        if ($agent->tenant_id !== null && $agent->tenant_id !== $tenant->id) {
            throw new RuntimeException('Forbidden: Cross-tenant tool execution blocked.');
        }

        // 5. Enforce human approval gate for sensitive tools
        $needsApproval = $this->approvalService->requiresApproval(
            $toolKey,
            (bool) $toolDef->requires_approval,
            (bool) $agentTool->requires_approval
        );

        if ($needsApproval && ! $preApproved) {
            $approval = $this->approvalService->requestApproval(
                tenant: $tenant,
                agent: $agent,
                actionSummary: "Approve tool [{$toolDef->name}] execution by {$agent->name}",
                proposedPayload: ['tool_key' => $toolKey, 'input' => $input],
                task: $task,
                requestedByUserId: $userId
            );

            $exec = ToolExecution::create([
                'idempotency_key' => $idempotencyKey,
                'tenant_id' => $tenant->id,
                'agent_id' => $agent->id,
                'task_id' => $task?->id,
                'user_id' => $userId,
                'tool_key' => $toolKey,
                'status' => 'awaiting_approval',
                'input_payload' => $input,
                'output_payload' => ['approval_request_id' => $approval->id],
                'duration_ms' => (int) ((microtime(true) - $start) * 1000),
            ]);

            return [
                'status' => 'awaiting_approval',
                'execution_id' => $exec->id,
                'approval_request_id' => $approval->id,
                'message' => "Human approval required before executing [{$toolKey}].",
            ];
        }

        // 6. Execute safe, bounded handler (no unrestricted shell execution)
        $output = $this->dispatchSafeHandler($toolKey, $input, $tenant, $agent);

        $exec = ToolExecution::create([
            'idempotency_key' => $idempotencyKey,
            'tenant_id' => $tenant->id,
            'agent_id' => $agent->id,
            'task_id' => $task?->id,
            'user_id' => $userId,
            'tool_key' => $toolKey,
            'status' => 'succeeded',
            'input_payload' => $input,
            'output_payload' => $output,
            'duration_ms' => (int) ((microtime(true) - $start) * 1000),
        ]);

        $this->audit->log('tool.executed', 'ToolExecution', $exec->id, [
            'tool_key' => $toolKey,
            'agent_id' => $agent->id,
        ], $tenant->id, $userId);

        return [
            'status' => 'succeeded',
            'execution_id' => $exec->id,
            'output' => $output,
        ];
    }

    private function dispatchSafeHandler(string $toolKey, array $input, Tenant $tenant, Agent $agent): array
    {
        return match ($toolKey) {
            'documents.create_report' => [
                'report_title' => $input['title'] ?? 'Generated Report',
                'generated_by' => $agent->name,
                'workspace' => $tenant->name,
                'summary' => $input['summary'] ?? 'Structured report generated.',
            ],
            'analytics.analyze_dataset' => [
                'metrics_evaluated' => count($input['rows'] ?? []),
                'status' => 'analyzed',
                'notes' => 'Dataset analyzed within tenant sandbox.',
            ],
            'email.draft' => [
                'to' => $input['to'] ?? '',
                'subject' => $input['subject'] ?? 'Draft Subject',
                'body' => $input['body'] ?? '',
                'status' => 'drafted',
            ],
            default => [
                'tool_key' => $toolKey,
                'status' => 'executed',
                'echo_input_keys' => array_keys($input),
            ],
        };
    }
}
