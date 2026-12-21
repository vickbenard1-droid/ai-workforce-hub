<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AgentMemory;
use App\Models\AgentTeam;
use App\Models\ApprovalRequest;
use App\Models\ExecutionEvent;
use App\Models\ExecutionRecord;
use App\Models\Task;
use App\Services\AgentEngine\AgentMemoryService;
use App\Services\AgentEngine\AgentOrchestrator;
use App\Services\AgentEngine\AgentRuntimeService;
use App\Services\AgentEngine\AgentToolRegistry;
use App\Services\AgentEngine\TaskDelegationService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AgentEngineController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AgentMemoryService $memoryService,
        private readonly AgentToolRegistry $toolRegistry,
        private readonly AgentRuntimeService $runtime,
        private readonly AgentOrchestrator $orchestrator,
        private readonly TaskDelegationService $delegationService
    ) {}

    public function listTools(): JsonResponse
    {
        return response()->json(['tools' => $this->toolRegistry->allEnabled()]);
    }

    public function listMemories(Request $request): JsonResponse
    {
        $query = AgentMemory::with('agent:id,name')->latest();
        if ($request->filled('memory_type')) {
            $query->where('memory_type', $request->string('memory_type'));
        }
        return response()->json(['memories' => $query->limit(100)->get()]);
    }

    public function storeMemory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'memory_type' => ['required', 'in:session,episodic,semantic,procedural'],
            'scope' => ['nullable', 'in:agent,workspace'],
            'agent_id' => ['nullable', 'integer'],
            'title' => ['nullable', 'string', 'max:200'],
            'content' => ['required', 'string', 'max:10000'],
            'tags' => ['nullable', 'array'],
        ]);

        $memory = $this->memoryService->store(
            tenantId: $this->tenantContext->id(),
            memoryType: $validated['memory_type'],
            content: $validated['content'],
            agentId: $validated['agent_id'] ?? null,
            scope: $validated['scope'] ?? 'workspace',
            title: $validated['title'] ?? null,
            tags: $validated['tags'] ?? [],
            userId: $request->user()->id
        );

        return response()->json(['memory' => $memory], 201);
    }

    public function searchMemories(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'query' => ['required', 'string', 'max:1000'],
            'agent_id' => ['nullable', 'integer'],
            'types' => ['nullable', 'array'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        $results = $this->memoryService->retrieve(
            tenantId: $this->tenantContext->id(),
            agentId: $validated['agent_id'] ?? null,
            query: $validated['query'],
            types: $validated['types'] ?? [],
            limit: $validated['limit'] ?? 6
        );

        return response()->json(['memories' => $results]);
    }

    public function deleteMemory(int $id): JsonResponse
    {
        $memory = AgentMemory::findOrFail($id);
        $memory->delete();
        return response()->json(['message' => 'Memory deleted.']);
    }

    public function executeAgent(Request $request, int $agentId): JsonResponse
    {
        $validated = $request->validate([
            'prompt' => ['required', 'string', 'max:8000'],
            'task_id' => ['nullable', 'integer'],
        ]);

        $tenant = $this->tenantContext->get();
        $agent = Agent::where('id', $agentId)
            ->where(fn ($q) => $q->where('tenant_id', $tenant->id)->orWhere('is_platform_agent', true))
            ->firstOrFail();

        $task = ! empty($validated['task_id']) ? Task::findOrFail($validated['task_id']) : null;

        $result = $this->runtime->run(
            agent: $agent,
            tenant: $tenant,
            prompt: $validated['prompt'],
            task: $task,
            userId: $request->user()->id
        );

        return response()->json(['execution' => $result]);
    }

    public function executeTask(Request $request, int $taskId): JsonResponse
    {
        $task = Task::with('agent')->findOrFail($taskId);
        $result = $this->orchestrator->executeTask($this->tenantContext->get(), $task, $request->user()->id);

        return response()->json(['execution' => $result]);
    }

    public function delegateTask(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'from_agent_id' => ['required', 'integer'],
            'to_agent_id' => ['required', 'integer'],
            'instructions' => ['required', 'string', 'max:4000'],
            'parent_task_id' => ['nullable', 'integer'],
            'depth' => ['nullable', 'integer', 'min:1'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
        ]);

        $tenant = $this->tenantContext->get();
        $from = Agent::findOrFail($validated['from_agent_id']);
        $to = Agent::findOrFail($validated['to_agent_id']);
        $parent = ! empty($validated['parent_task_id']) ? Task::findOrFail($validated['parent_task_id']) : null;

        $delegation = $this->delegationService->delegate(
            tenant: $tenant,
            fromAgent: $from,
            toAgent: $to,
            instructions: $validated['instructions'],
            parentTask: $parent,
            currentDepth: (int) ($validated['depth'] ?? 1),
            userId: $request->user()->id,
            idempotencyKey: $validated['idempotency_key'] ?? null
        );

        return response()->json(['delegation' => $delegation], 201);
    }

    public function listTeams(): JsonResponse
    {
        $teams = AgentTeam::with(['manager:id,name,department', 'members:id,name,department,status'])
            ->orderBy('department')
            ->get();

        return response()->json(['teams' => $teams]);
    }

    public function storeTeam(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'department' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'manager_agent_id' => ['nullable', 'integer'],
            'team_instructions' => ['nullable', 'string'],
        ]);

        $team = AgentTeam::create([
            ...$validated,
            'tenant_id' => $this->tenantContext->id(),
            'status' => 'active',
        ]);

        return response()->json(['team' => $team], 201);
    }

    public function monitoring(): JsonResponse
    {
        $tenantId = $this->tenantContext->id();

        return response()->json([
            'metrics' => [
                'active_employees' => Agent::where('tenant_id', $tenantId)->where('status', 'active')->count(),
                'running_tasks' => Task::where('status', 'running')->count(),
                'completed_tasks' => Task::where('status', 'completed')->count(),
                'failed_tasks' => Task::where('status', 'failed')->count(),
                'pending_approvals' => ApprovalRequest::where('status', 'pending')->count(),
                'total_credits_used' => (int) ExecutionRecord::sum('credits_used'),
                'avg_latency_ms' => (int) round((float) ExecutionRecord::avg('latency_ms')),
            ],
            'recent_events' => ExecutionEvent::latest('created_at')->limit(25)->get(),
            'recent_executions' => ExecutionRecord::with(['agent:id,name,department', 'model:id,display_name'])
                ->latest()
                ->limit(25)
                ->get(),
        ]);
    }
}
