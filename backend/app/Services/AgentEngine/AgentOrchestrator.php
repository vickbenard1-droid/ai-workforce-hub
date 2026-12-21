<?php

namespace App\Services\AgentEngine;

use App\Models\Task;
use App\Models\Tenant;
use Illuminate\Support\Collection;
use RuntimeException;

class AgentOrchestrator
{
    public const MAX_PARALLEL_TASKS = 5;

    public function __construct(private readonly AgentRuntimeService $runtime) {}

    /**
     * Check whether a task's parent dependency has completed successfully.
     */
    public function canExecute(Task $task): bool
    {
        if ($task->status === 'awaiting_approval') {
            return false;
        }

        if ($task->depends_on_task_id) {
            $parent = Task::withoutGlobalScope('tenant')->find($task->depends_on_task_id);
            if (! $parent || $parent->status !== 'completed') {
                return false;
            }
        }

        return true;
    }

    /**
     * Execute a single task if dependencies and approval gates are satisfied.
     */
    public function executeTask(Tenant $tenant, Task $task, ?int $userId = null): array
    {
        if ($task->tenant_id !== $tenant->id) {
            throw new RuntimeException('Forbidden: Cross-tenant task execution blocked.');
        }

        if ($task->status === 'awaiting_approval') {
            return ['task_id' => $task->id, 'state' => 'awaiting_approval', 'message' => 'Task is awaiting human approval.'];
        }

        if (! $this->canExecute($task)) {
            throw new RuntimeException("Task #{$task->id} cannot start until its parent dependency task is completed.");
        }

        $agent = $task->agent;
        if (! $agent) {
            throw new RuntimeException("Task #{$task->id} has no assigned agent.");
        }

        return $this->runtime->run(
            agent: $agent,
            tenant: $tenant,
            prompt: trim($task->title . "\n\n" . ($task->description ?? '')),
            task: $task,
            userId: $userId
        );
    }

    /**
     * Execute a bounded batch of independent tasks (parallel-ready batching).
     */
    public function executeBatch(Tenant $tenant, Collection $tasks, ?int $userId = null): array
    {
        if ($tasks->count() > self::MAX_PARALLEL_TASKS) {
            throw new RuntimeException('Batch exceeds maximum parallel execution limit (' . self::MAX_PARALLEL_TASKS . ').');
        }

        $results = [];
        foreach ($tasks as $task) {
            if (! $this->canExecute($task)) {
                $results[$task->id] = [
                    'state' => $task->status === 'awaiting_approval' ? 'awaiting_approval' : 'blocked_by_dependency',
                ];
                continue;
            }
            $results[$task->id] = $this->executeTask($tenant, $task, $userId);
        }

        return $results;
    }
}
