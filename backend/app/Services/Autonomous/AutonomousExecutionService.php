<?php

namespace App\Services\Autonomous;

use App\Models\Agent;
use App\Models\AutonomousExecutionPlan;
use App\Models\Tenant;
use App\Services\AuditLogger;
use RuntimeException;

class AutonomousExecutionService
{
    public const VALID_MODES = ['supervised', 'semi_autonomous', 'autonomous'];

    public function __construct(private readonly AuditLogger $audit) {}

    public function createAndStartPlan(
        Tenant $tenant,
        string $objective,
        string $mode = 'supervised',
        array $budgetLimits = [],
        ?int $userId = null
    ): AutonomousExecutionPlan {
        if (! in_array($mode, self::VALID_MODES, true)) {
            throw new RuntimeException("Invalid execution mode [{$mode}].");
        }

        $limits = [
            'max_credits' => (int) ($budgetLimits['max_credits'] ?? 500),
            'max_tool_calls' => (int) ($budgetLimits['max_tool_calls'] ?? 10),
            'max_delegations' => (int) ($budgetLimits['max_delegations'] ?? 3),
            'max_duration_seconds' => (int) ($budgetLimits['max_duration_seconds'] ?? 300),
        ];

        // Decompose objective into cross-department subtasks
        $subtasks = $this->planSubtasks($objective);

        $status = $mode === 'supervised' ? 'awaiting_approval' : 'running';

        $plan = AutonomousExecutionPlan::create([
            'tenant_id' => $tenant->id,
            'created_by_user_id' => $userId,
            'objective' => $objective,
            'mode' => $mode,
            'status' => $status,
            'subtasks' => $subtasks,
            'budget_limits' => $limits,
            'started_at' => now(),
        ]);

        $this->audit->log('autonomous.plan_created', 'AutonomousExecutionPlan', $plan->id, [
            'mode' => $mode,
            'subtasks_count' => count($subtasks),
        ], $tenant->id, $userId);

        return $plan;
    }

    public function pause(AutonomousExecutionPlan $plan): AutonomousExecutionPlan
    {
        $plan->update(['status' => 'paused']);
        return $plan->fresh();
    }

    public function resume(AutonomousExecutionPlan $plan): AutonomousExecutionPlan
    {
        if ($plan->status !== 'paused') {
            throw new RuntimeException('Only paused autonomous plans can be resumed.');
        }
        $plan->update(['status' => 'running']);
        return $plan->fresh();
    }

    public function cancel(AutonomousExecutionPlan $plan): AutonomousExecutionPlan
    {
        $plan->update(['status' => 'cancelled', 'completed_at' => now()]);
        return $plan->fresh();
    }

    private function planSubtasks(string $objective): array
    {
        $departments = [
            ['department' => 'Executive Office', 'agent' => 'Executive Assistant', 'step' => 'Coordinate objective & consolidate final deliverable'],
            ['department' => 'Finance', 'agent' => 'Finance Analyst', 'step' => 'Review financial metrics & budget impact'],
            ['department' => 'Marketing and Communications', 'agent' => 'Marketing Specialist', 'step' => 'Analyze campaign and growth performance'],
            ['department' => 'Research and Intelligence', 'agent' => 'Research Analyst', 'step' => 'Gather market intelligence & benchmarks'],
        ];

        return array_map(fn ($d, $idx) => [
            'step_order' => $idx + 1,
            'department' => $d['department'],
            'assigned_agent' => $d['agent'],
            'description' => "{$d['step']} for: {$objective}",
            'status' => 'pending',
        ], $departments, array_keys($departments));
    }
}
