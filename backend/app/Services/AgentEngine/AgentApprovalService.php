<?php

namespace App\Services\AgentEngine;

use App\Models\Agent;
use App\Models\ApprovalRequest;
use App\Models\Task;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AuditLogger;
use RuntimeException;

class AgentApprovalService
{
    public const SENSITIVE_TOOLS = [
        'email.send',
        'social.publish_post',
        'payments.execute',
        'development.deploy_prod',
        'data.delete_critical',
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    public function requiresApproval(string $toolKey, bool $toolFlag = false, bool $agentToolFlag = false): bool
    {
        return $toolFlag || $agentToolFlag || in_array($toolKey, self::SENSITIVE_TOOLS, true);
    }

    public function requestApproval(
        Tenant $tenant,
        Agent $agent,
        string $actionSummary,
        array $proposedPayload = [],
        ?Task $task = null,
        ?int $requestedByUserId = null
    ): ApprovalRequest {
        if (! $task) {
            $task = Task::create([
                'tenant_id' => $tenant->id,
                'agent_id' => $agent->id,
                'created_by_user_id' => $requestedByUserId,
                'title' => substr($actionSummary, 0, 180),
                'status' => 'awaiting_approval',
                'requires_approval' => true,
            ]);
        }

        $approval = ApprovalRequest::create([
            'tenant_id' => $tenant->id,
            'task_id' => $task->id,
            'agent_id' => $agent->id,
            'requested_by_user_id' => $requestedByUserId,
            'action_summary' => $actionSummary,
            'proposed_payload' => $proposedPayload,
            'status' => 'pending',
        ]);

        $this->audit->log('approval.requested', 'ApprovalRequest', $approval->id, [
            'agent_id' => $agent->id,
            'summary' => $actionSummary,
        ], $tenant->id, $requestedByUserId);

        return $approval;
    }

    public function review(ApprovalRequest $approval, User $reviewer, string $decision, ?string $notes = null): ApprovalRequest
    {
        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw new RuntimeException('Invalid approval decision.');
        }

        if ($approval->status !== 'pending') {
            throw new RuntimeException('Approval request has already been processed.');
        }

        $approval->update([
            'status' => $decision,
            'reviewed_by_user_id' => $reviewer->id,
            'review_notes' => $notes,
            'reviewed_at' => now(),
        ]);

        if ($approval->task) {
            $approval->task->update([
                'status' => $decision === 'approved' ? 'queued' : 'canceled',
            ]);
        }

        $this->audit->log('approval.' . $decision, 'ApprovalRequest', $approval->id, [
            'task_id' => $approval->task_id,
            'notes' => $notes,
        ], $approval->tenant_id, $reviewer->id);

        return $approval->fresh('task');
    }
}
