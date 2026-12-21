<?php

namespace App\Services\AgentEngine;

use App\Models\Agent;
use App\Models\AgentDelegation;
use App\Models\Task;
use App\Models\Tenant;
use App\Services\AuditLogger;
use RuntimeException;

class TaskDelegationService
{
    public const MAX_DELEGATION_DEPTH = 3;

    public function __construct(private readonly AuditLogger $audit) {}

    public function delegate(
        Tenant $tenant,
        Agent $fromAgent,
        Agent $toAgent,
        string $instructions,
        ?Task $parentTask = null,
        int $currentDepth = 1,
        ?int $userId = null,
        ?string $idempotencyKey = null
    ): AgentDelegation {
        if ($idempotencyKey) {
            $existing = AgentDelegation::withoutGlobalScope('tenant')
                ->where('idempotency_key', $idempotencyKey)
                ->first();
            if ($existing) {
                return $existing;
            }
        }

        // Prevent self-delegation / circular loop
        if ($fromAgent->id === $toAgent->id) {
            throw new RuntimeException('Circular delegation blocked: an agent cannot delegate to itself.');
        }

        // Prevent infinite delegation depth
        if ($currentDepth > self::MAX_DELEGATION_DEPTH) {
            throw new RuntimeException('Maximum delegation depth (' . self::MAX_DELEGATION_DEPTH . ') exceeded.');
        }

        // Strict tenant isolation on both agents
        if (($fromAgent->tenant_id !== null && $fromAgent->tenant_id !== $tenant->id) ||
            ($toAgent->tenant_id !== null && $toAgent->tenant_id !== $tenant->id)) {
            throw new RuntimeException('Forbidden: Cross-tenant agent delegation is not permitted.');
        }

        $childTask = Task::create([
            'tenant_id' => $tenant->id,
            'agent_id' => $toAgent->id,
            'created_by_user_id' => $userId,
            'depends_on_task_id' => null,
            'title' => "Delegated from {$fromAgent->name}: " . substr($instructions, 0, 120),
            'description' => $instructions,
            'priority' => $parentTask?->priority ?? 'medium',
            'status' => 'queued',
            'requires_approval' => false,
        ]);

        $delegation = AgentDelegation::create([
            'idempotency_key' => $idempotencyKey,
            'tenant_id' => $tenant->id,
            'from_agent_id' => $fromAgent->id,
            'to_agent_id' => $toAgent->id,
            'parent_task_id' => $parentTask?->id,
            'delegated_task_id' => $childTask->id,
            'depth' => $currentDepth,
            'status' => 'accepted',
            'instructions' => $instructions,
        ]);

        $this->audit->log('agent.delegated', 'AgentDelegation', $delegation->id, [
            'from_agent_id' => $fromAgent->id,
            'to_agent_id' => $toAgent->id,
            'depth' => $currentDepth,
        ], $tenant->id, $userId);

        return $delegation->load(['fromAgent', 'toAgent', 'delegatedTask']);
    }
}
