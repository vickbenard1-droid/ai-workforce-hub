<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Workflow;
use App\Models\WorkflowExecution;
use App\Models\WorkflowTemplate;
use App\Models\WorkflowVersion;
use App\Services\TenantContext;
use App\Services\Workflow\WorkflowEngineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WorkflowController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly WorkflowEngineService $engine
    ) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'workflows' => Workflow::latest()->get(),
            'templates' => WorkflowTemplate::where('is_active', true)->get(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'definition' => ['required', 'array'],
            'status' => ['nullable', 'in:draft,active,paused,archived'],
        ]);

        $workflow = Workflow::create([
            'tenant_id' => $this->tenantContext->id(),
            'created_by_user_id' => $request->user()->id,
            'name' => $validated['name'],
            'description' => $validated['description'] ?? null,
            'definition' => $validated['definition'],
            'status' => $validated['status'] ?? 'draft',
        ]);

        WorkflowVersion::create([
            'workflow_id' => $workflow->id,
            'version_number' => 1,
            'nodes' => $validated['definition']['nodes'] ?? [],
            'edges' => $validated['definition']['edges'] ?? [],
            'trigger_config' => $validated['definition']['trigger_config'] ?? [],
            'change_summary' => 'Initial workflow version',
            'created_by_user_id' => $request->user()->id,
        ]);

        return response()->json(['workflow' => $workflow], 201);
    }

    public function show(int $workflowId): JsonResponse
    {
        return response()->json(['workflow' => Workflow::findOrFail($workflowId)]);
    }

    public function update(Request $request, int $workflowId): JsonResponse
    {
        $workflow = Workflow::findOrFail($workflowId);
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'definition' => ['sometimes', 'array'],
            'status' => ['sometimes', 'in:draft,active,paused,archived'],
        ]);

        $workflow->update($validated);
        return response()->json(['workflow' => $workflow->fresh()]);
    }

    public function destroy(int $workflowId): JsonResponse
    {
        Workflow::findOrFail($workflowId)->delete();
        return response()->json(['message' => 'Workflow deleted.']);
    }

    public function validateWorkflow(int $workflowId): JsonResponse
    {
        $workflow = Workflow::findOrFail($workflowId);
        return response()->json($this->engine->validate($workflow));
    }

    public function activate(int $workflowId): JsonResponse
    {
        $workflow = Workflow::findOrFail($workflowId);
        $validation = $this->engine->validate($workflow);
        if (! $validation['valid']) {
            return response()->json(['message' => 'Cannot activate invalid workflow.', 'errors' => $validation['errors']], 422);
        }
        $workflow->update(['status' => 'active']);
        return response()->json(['workflow' => $workflow->fresh()]);
    }

    public function pause(int $workflowId): JsonResponse
    {
        $workflow = Workflow::findOrFail($workflowId);
        $workflow->update(['status' => 'paused']);
        return response()->json(['workflow' => $workflow->fresh()]);
    }

    public function execute(Request $request, int $workflowId): JsonResponse
    {
        $workflow = Workflow::findOrFail($workflowId);
        $execution = $this->engine->execute(
            tenant: $this->tenantContext->get(),
            workflow: $workflow,
            inputPayload: $request->input('input', []),
            triggerType: $request->input('trigger_type', 'manual'),
            userId: $request->user()->id,
            idempotencyKey: $request->input('idempotency_key')
        );

        return response()->json(['execution' => $execution], 201);
    }

    public function executions(int $workflowId): JsonResponse
    {
        $workflow = Workflow::findOrFail($workflowId);
        return response()->json([
            'executions' => WorkflowExecution::where('workflow_id', $workflow->id)->latest()->limit(50)->get(),
        ]);
    }
}
