<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\ApprovalRequest;
use App\Models\Task;
use App\Models\TaskStep;
use App\Models\Workflow;
use App\Services\AuditLogger;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TaskOrchestrationController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $audit
    ) {}

    public function index(): JsonResponse
    {
        $tasks = Task::with(['agent:id,name,department', 'steps', 'approvals', 'executions'])
            ->latest()
            ->get();

        $workflows = Workflow::latest()->get();
        $pendingApprovals = ApprovalRequest::with(['task:id,title,status', 'agent:id,name'])
            ->where('status', 'pending')
            ->latest()
            ->get();

        return response()->json([
            'tasks' => $tasks,
            'workflows' => $workflows,
            'pending_approvals' => $pendingApprovals,
        ]);
    }

    public function storeTask(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'agent_id' => ['nullable', 'integer'],
            'workflow_id' => ['nullable', 'integer'],
            'depends_on_task_id' => ['nullable', 'integer'],
            'priority' => ['nullable', 'in:low,medium,high,urgent'],
            'requires_approval' => ['nullable', 'boolean'],
            'max_retries' => ['nullable', 'integer', 'min:0', 'max:5'],
            'timeout_seconds' => ['nullable', 'integer', 'min:10', 'max:600'],
            'steps' => ['nullable', 'array'],
        ]);

        $tenantId = $this->tenantContext->id();

        // Ensure referenced agent belongs to this tenant or is a platform agent
        if (! empty($validated['agent_id'])) {
            $agentExists = Agent::where('id', $validated['agent_id'])
                ->where(fn ($q) => $q->where('tenant_id', $tenantId)->orWhere('is_platform_agent', true))
                ->exists();
            if (! $agentExists) {
                return response()->json(['message' => 'Assigned agent is not accessible in this workspace.'], 403);
            }
        }

        // Ensure dependency task belongs to this tenant
        if (! empty($validated['depends_on_task_id'])) {
            Task::findOrFail($validated['depends_on_task_id']);
        }

        $requiresApproval = (bool) ($validated['requires_approval'] ?? true);

        $task = Task::create([
            'tenant_id' => $tenantId,
            'workflow_id' => $validated['workflow_id'] ?? null,
            'agent_id' => $validated['agent_id'] ?? null,
            'created_by_user_id' => $request->user()->id,
            'depends_on_task_id' => $validated['depends_on_task_id'] ?? null,
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'priority' => $validated['priority'] ?? 'medium',
            'status' => $requiresApproval ? 'awaiting_approval' : 'queued',
            'requires_approval' => $requiresApproval,
            'max_retries' => $validated['max_retries'] ?? 3,
            'timeout_seconds' => $validated['timeout_seconds'] ?? 120,
        ]);

        foreach ($validated['steps'] ?? [] as $index => $step) {
            TaskStep::create([
                'tenant_id' => $tenantId,
                'task_id' => $task->id,
                'agent_id' => $step['agent_id'] ?? $task->agent_id,
                'step_order' => $index + 1,
                'title' => is_array($step) ? ($step['title'] ?? 'Step ' . ($index + 1)) : (string) $step,
                'status' => 'pending',
            ]);
        }

        if ($requiresApproval) {
            ApprovalRequest::create([
                'tenant_id' => $tenantId,
                'task_id' => $task->id,
                'agent_id' => $task->agent_id,
                'requested_by_user_id' => $request->user()->id,
                'action_summary' => "Approve execution of task: {$task->title}",
                'proposed_payload' => ['task_id' => $task->id, 'priority' => $task->priority],
                'status' => 'pending',
            ]);
        }

        $this->audit->log('task.created', 'Task', $task->id, [
            'title' => $task->title,
            'requires_approval' => $requiresApproval,
        ]);

        return response()->json(['task' => $task->load(['agent', 'steps', 'approvals'])], 201);
    }

    public function reviewApproval(Request $request, int $approvalId): JsonResponse
    {
        $validated = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'review_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $approval = ApprovalRequest::with('task')->findOrFail($approvalId);

        if ($approval->status !== 'pending') {
            return response()->json(['message' => 'Approval request has already been reviewed.'], 422);
        }

        $approval->update([
            'status' => $validated['decision'],
            'reviewed_by_user_id' => $request->user()->id,
            'review_notes' => $validated['review_notes'] ?? null,
            'reviewed_at' => now(),
        ]);

        if ($approval->task) {
            $approval->task->update([
                'status' => $validated['decision'] === 'approved' ? 'queued' : 'canceled',
            ]);
        }

        $this->audit->log('approval.' . $validated['decision'], 'ApprovalRequest', $approval->id, [
            'task_id' => $approval->task_id,
        ]);

        return response()->json(['approval' => $approval->fresh('task')]);
    }

    public function retryTask(int $taskId): JsonResponse
    {
        $task = Task::findOrFail($taskId);

        if ($task->retry_count >= $task->max_retries) {
            return response()->json(['message' => 'Maximum retry limit reached for this task.'], 422);
        }

        $task->update([
            'retry_count' => $task->retry_count + 1,
            'status' => 'queued',
            'error_message' => null,
        ]);

        $this->audit->log('task.retried', 'Task', $task->id, ['retry_count' => $task->retry_count]);

        return response()->json(['task' => $task]);
    }
}
