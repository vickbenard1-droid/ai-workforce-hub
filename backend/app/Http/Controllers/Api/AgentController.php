<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AgentPermission;
use App\Models\AgentTool;
use App\Models\AgentVersion;
use App\Services\AuditLogger;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AgentController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $audit
    ) {}

    public function index(): JsonResponse
    {
        $tenantId = $this->tenantContext->id();

        $agents = Agent::with(['aiModel.provider:id,name,slug', 'tools', 'permissions'])
            ->where('tenant_id', $tenantId)
            ->latest()
            ->get();

        return response()->json(['agents' => $agents]);
    }

    public function marketplace(): JsonResponse
    {
        $agents = Agent::with(['aiModel.provider:id,name,slug', 'tools'])
            ->where('is_platform_agent', true)
            ->where('status', 'active')
            ->orderBy('department')
            ->get();

        return response()->json(['agents' => $agents]);
    }

    public function store(Request $request): JsonResponse
    {
        $tenant = $this->tenantContext->get();
        $plan = $tenant->activeSubscription?->plan;

        if ($plan && ! $plan->allow_custom_agents) {
            return response()->json(['message' => 'Your current plan does not allow custom agents.'], 403);
        }

        $currentAgentCount = Agent::where('tenant_id', $tenant->id)->count();
        if ($plan && $currentAgentCount >= $plan->max_agents) {
            return response()->json([
                'message' => "Agent limit ({$plan->max_agents}) reached for your current subscription plan.",
            ], 422);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'department' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string'],
            'system_instructions' => ['required', 'string'],
            'personality' => ['nullable', 'string'],
            'operational_instructions' => ['nullable', 'string'],
            'ai_model_id' => ['nullable', 'integer', 'exists:ai_models,id'],
            'knowledge_sources' => ['nullable', 'array'],
            'memory_config' => ['nullable', 'array'],
            'execution_limits' => ['nullable', 'array'],
            'tools' => ['nullable', 'array'],
            'permissions' => ['nullable', 'array'],
        ]);

        $agent = DB::transaction(function () use ($validated, $tenant, $request) {
            $agent = Agent::create([
                'tenant_id' => $tenant->id,
                'created_by_user_id' => $request->user()->id,
                'ai_model_id' => $validated['ai_model_id'] ?? null,
                'name' => $validated['name'],
                'department' => $validated['department'],
                'description' => $validated['description'] ?? null,
                'system_instructions' => $validated['system_instructions'],
                'personality' => $validated['personality'] ?? null,
                'operational_instructions' => $validated['operational_instructions'] ?? null,
                'knowledge_sources' => $validated['knowledge_sources'] ?? [],
                'memory_config' => $validated['memory_config'] ?? ['enabled' => true, 'window' => 20],
                'execution_limits' => $validated['execution_limits'] ?? [
                    'max_tokens' => 2048,
                    'max_steps' => 5,
                    'timeout_seconds' => 120,
                    'require_approval' => true,
                ],
                'is_platform_agent' => false,
                'status' => 'active',
                'current_version' => 1,
            ]);

            AgentVersion::create([
                'agent_id' => $agent->id,
                'version_number' => 1,
                'ai_model_id' => $agent->ai_model_id,
                'system_instructions' => $agent->system_instructions,
                'personality' => $agent->personality,
                'operational_instructions' => $agent->operational_instructions,
                'config_snapshot' => $agent->only(['knowledge_sources', 'memory_config', 'execution_limits']),
                'change_summary' => 'Initial agent version',
                'created_by_user_id' => $request->user()->id,
            ]);

            foreach ($validated['tools'] ?? [] as $tool) {
                AgentTool::create([
                    'agent_id' => $agent->id,
                    'tool_key' => $tool['tool_key'],
                    'name' => $tool['name'] ?? $tool['tool_key'],
                    'description' => $tool['description'] ?? null,
                    'requires_approval' => (bool) ($tool['requires_approval'] ?? false),
                    'is_enabled' => (bool) ($tool['is_enabled'] ?? true),
                ]);
            }

            foreach ($validated['permissions'] ?? [] as $perm) {
                AgentPermission::create([
                    'agent_id' => $agent->id,
                    'permission_key' => $perm['permission_key'],
                    'is_allowed' => (bool) ($perm['is_allowed'] ?? true),
                    'requires_human_approval' => (bool) ($perm['requires_human_approval'] ?? false),
                ]);
            }

            return $agent;
        });

        $this->audit->log('agent.created', 'Agent', $agent->id, ['name' => $agent->name]);

        return response()->json([
            'agent' => $agent->load(['aiModel.provider', 'tools', 'permissions', 'versions']),
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $agent = Agent::with(['aiModel.provider', 'tools', 'permissions', 'versions'])
            ->where('tenant_id', $this->tenantContext->id())
            ->findOrFail($id);

        return response()->json(['agent' => $agent]);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $agent = Agent::where('tenant_id', $this->tenantContext->id())->findOrFail($id);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'department' => ['sometimes', 'string', 'max:80'],
            'description' => ['nullable', 'string'],
            'system_instructions' => ['sometimes', 'string'],
            'personality' => ['nullable', 'string'],
            'operational_instructions' => ['nullable', 'string'],
            'ai_model_id' => ['nullable', 'integer', 'exists:ai_models,id'],
            'status' => ['sometimes', 'in:active,inactive,archived'],
            'execution_limits' => ['nullable', 'array'],
            'change_summary' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($agent, $validated, $request) {
            $nextVersion = $agent->current_version + 1;
            $agent->fill($validated);
            $agent->current_version = $nextVersion;
            $agent->save();

            AgentVersion::create([
                'agent_id' => $agent->id,
                'version_number' => $nextVersion,
                'ai_model_id' => $agent->ai_model_id,
                'system_instructions' => $agent->system_instructions,
                'personality' => $agent->personality,
                'operational_instructions' => $agent->operational_instructions,
                'config_snapshot' => $agent->only(['knowledge_sources', 'memory_config', 'execution_limits']),
                'change_summary' => $validated['change_summary'] ?? "Updated to v{$nextVersion}",
                'created_by_user_id' => $request->user()->id,
            ]);
        });

        $this->audit->log('agent.updated', 'Agent', $agent->id, ['version' => $agent->current_version]);

        return response()->json(['agent' => $agent->fresh(['aiModel.provider', 'tools', 'permissions', 'versions'])]);
    }

    public function deployFromMarketplace(Request $request, int $platformAgentId): JsonResponse
    {
        $template = Agent::where('is_platform_agent', true)->where('status', 'active')->findOrFail($platformAgentId);
        $tenant = $this->tenantContext->get();

        $cloned = Agent::create([
            'tenant_id' => $tenant->id,
            'created_by_user_id' => $request->user()->id,
            'ai_model_id' => $template->ai_model_id,
            'name' => $template->name,
            'department' => $template->department,
            'description' => $template->description,
            'system_instructions' => $template->system_instructions,
            'personality' => $template->personality,
            'operational_instructions' => $template->operational_instructions,
            'knowledge_sources' => [],
            'memory_config' => $template->memory_config,
            'execution_limits' => $template->execution_limits,
            'is_platform_agent' => false,
            'status' => 'active',
            'current_version' => 1,
        ]);

        AgentVersion::create([
            'agent_id' => $cloned->id,
            'version_number' => 1,
            'ai_model_id' => $cloned->ai_model_id,
            'system_instructions' => $cloned->system_instructions,
            'personality' => $cloned->personality,
            'operational_instructions' => $cloned->operational_instructions,
            'change_summary' => "Deployed from Marketplace template #{$template->id}",
            'created_by_user_id' => $request->user()->id,
        ]);

        $this->audit->log('agent.deployed_from_marketplace', 'Agent', $cloned->id, ['template_id' => $template->id]);

        return response()->json(['agent' => $cloned->load(['aiModel.provider', 'versions'])], 201);
    }

    public function destroy(int $id): JsonResponse
    {
        $agent = Agent::where('tenant_id', $this->tenantContext->id())->findOrFail($id);
        $agent->delete();

        $this->audit->log('agent.deleted', 'Agent', $id);

        return response()->json(['message' => 'Agent deleted successfully.']);
    }
}
