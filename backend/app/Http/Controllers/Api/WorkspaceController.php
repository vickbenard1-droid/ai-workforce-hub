<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AgentSession;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\ApprovalRequest;
use App\Models\CreditWallet;
use App\Models\ExecutionRecord;
use App\Models\Integration;
use App\Models\KnowledgeDocument;
use App\Models\ProviderCredential;
use App\Models\Task;
use App\Models\TenantMembership;
use App\Services\AiGateway\AiModelGateway;
use App\Services\AiGateway\DTO\AiRequest;
use App\Services\AiGateway\ModelRouter;
use App\Services\AuditLogger;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WorkspaceController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $audit,
        private readonly AiModelGateway $gateway
    ) {}

    public function overview(): JsonResponse
    {
        $tenant = $this->tenantContext->get();
        $wallet = CreditWallet::first();
        $subscription = $tenant->activeSubscription()->with('plan')->first();

        return response()->json([
            'workspace' => $tenant,
            'metrics' => [
                'active_agents' => Agent::where('tenant_id', $tenant->id)->where('status', 'active')->count(),
                'total_tasks' => Task::count(),
                'pending_approvals' => ApprovalRequest::where('status', 'pending')->count(),
                'team_members' => TenantMembership::where('tenant_id', $tenant->id)->where('status', 'active')->count(),
                'knowledge_documents' => KnowledgeDocument::count(),
                'credit_balance' => $wallet?->balance ?? 0,
                'credits_used_total' => $wallet?->lifetime_debited ?? 0,
                'total_executions' => ExecutionRecord::count(),
            ],
            'subscription' => $subscription,
            'recent_tasks' => Task::with('agent:id,name')->latest()->limit(5)->get(),
            'recent_executions' => ExecutionRecord::with(['agent:id,name', 'model:id,display_name'])->latest()->limit(5)->get(),
        ]);
    }

    public function listModels(): JsonResponse
    {
        $models = AiModel::with('provider:id,name,slug,status,supports_streaming,supports_tools')
            ->where('is_active', true)
            ->whereHas('provider', fn ($q) => $q->where('is_platform_enabled', true))
            ->get();

        return response()->json(['models' => $models]);
    }

    public function routeModel(Request $request, ModelRouter $router): JsonResponse
    {
        $validated = $request->validate([
            'mode' => ['nullable', 'in:auto,manual'],
            'manual_model_id' => ['nullable', 'integer'],
            'task_type' => ['nullable', 'string', 'max:64'],
            'required_capabilities' => ['nullable', 'array'],
            'preferred_provider_slug' => ['nullable', 'string', 'max:64'],
            'max_credits_per_1k' => ['nullable', 'integer', 'min:1'],
        ]);

        $model = $router->select([
            ...$validated,
            'tenant' => $this->tenantContext->get(),
        ]);

        return response()->json(['model' => $model->load('provider:id,name,slug,status')]);
    }

    public function usageAnalytics(): JsonResponse
    {
        $records = ExecutionRecord::with(['provider:id,name,slug', 'model:id,display_name', 'agent:id,name'])
            ->latest()
            ->limit(100)
            ->get();

        return response()->json([
            'summary' => [
                'total_executions' => $records->count(),
                'succeeded' => $records->where('status', 'succeeded')->count(),
                'failed' => $records->where('status', 'failed')->count(),
                'total_tokens' => (int) $records->sum('total_tokens'),
                'total_credits_used' => (int) $records->sum('credits_used'),
                'total_estimated_cost' => round((float) $records->sum('estimated_cost'), 6),
            ],
            'executions' => $records,
        ]);
    }

    public function listCredentials(): JsonResponse
    {
        $tenantId = $this->tenantContext->id();

        $credentials = ProviderCredential::with('provider:id,name,slug,driver,status')
            ->where('tenant_id', $tenantId)
            ->where('mode', 'byok')
            ->latest()
            ->get();

        $providers = AiProvider::where('is_platform_enabled', true)->get(['id', 'name', 'slug', 'driver', 'status']);

        return response()->json([
            'credentials' => $credentials,
            'providers' => $providers,
        ]);
    }

    public function storeCredential(Request $request): JsonResponse
    {
        $tenant = $this->tenantContext->get();
        $plan = $tenant->activeSubscription?->plan;

        if ($plan && ! $plan->allow_byok) {
            return response()->json(['message' => 'BYOK credentials require a Pro or Enterprise plan.'], 403);
        }

        $validated = $request->validate([
            'ai_provider_id' => ['required', 'integer', 'exists:ai_providers,id'],
            'label' => ['nullable', 'string', 'max:100'],
            'api_key' => ['required', 'string', 'min:8'],
        ]);

        $keyHint = '...' . substr($validated['api_key'], -4);

        $credential = ProviderCredential::updateOrCreate(
            [
                'tenant_id' => $tenant->id,
                'ai_provider_id' => $validated['ai_provider_id'],
                'mode' => 'byok',
            ],
            [
                'label' => $validated['label'] ?? 'Workspace BYOK Key',
                'encrypted_api_key' => $validated['api_key'],
                'key_hint' => $keyHint,
                'is_active' => true,
            ]
        );

        $this->audit->log('provider_credential.saved', 'ProviderCredential', $credential->id, [
            'ai_provider_id' => $validated['ai_provider_id'],
            'mode' => 'byok',
        ]);

        return response()->json(['credential' => $credential->load('provider:id,name,slug')], 201);
    }

    public function listKnowledge(): JsonResponse
    {
        return response()->json([
            'documents' => KnowledgeDocument::with('uploader:id,name')->latest()->get(),
        ]);
    }

    public function storeKnowledge(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'content_excerpt' => ['nullable', 'string', 'max:20000'],
            'file' => ['nullable', 'file', 'max:10240', 'mimes:pdf,txt,md,csv,docx,json'],
        ]);

        $file = $request->file('file');
        $storagePath = null;
        $fileName = null;
        $mimeType = null;
        $size = 0;

        if ($file) {
            $storagePath = $file->store('knowledge/' . $this->tenantContext->id(), 'local');
            $fileName = $file->getClientOriginalName();
            $mimeType = $file->getClientMimeType();
            $size = $file->getSize();
        }

        $doc = KnowledgeDocument::create([
            'tenant_id' => $this->tenantContext->id(),
            'uploaded_by_user_id' => $request->user()->id,
            'title' => $validated['title'],
            'file_name' => $fileName,
            'mime_type' => $mimeType,
            'file_size_bytes' => $size,
            'storage_path' => $storagePath,
            'content_excerpt' => $validated['content_excerpt'] ?? null,
            'status' => 'ready',
        ]);

        $this->audit->log('knowledge.uploaded', 'KnowledgeDocument', $doc->id, ['title' => $doc->title]);

        return response()->json(['document' => $doc], 201);
    }

    public function listIntegrations(): JsonResponse
    {
        return response()->json([
            'integrations' => Integration::latest()->get(),
        ]);
    }

    public function storeIntegration(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'provider' => ['required', 'string', 'max:64'],
            'name' => ['required', 'string', 'max:120'],
            'settings' => ['nullable', 'array'],
        ]);

        $integration = Integration::create([
            'tenant_id' => $this->tenantContext->id(),
            'provider' => $validated['provider'],
            'name' => $validated['name'],
            'status' => 'connected',
            'settings' => $validated['settings'] ?? [],
            'last_synced_at' => now(),
        ]);

        $this->audit->log('integration.connected', 'Integration', $integration->id, ['provider' => $integration->provider]);

        return response()->json(['integration' => $integration], 201);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:150'],
            'industry' => ['nullable', 'string', 'max:100'],
            'settings' => ['nullable', 'array'],
        ]);

        $tenant = $this->tenantContext->get();
        $tenant->update($validated);

        $this->audit->log('workspace.settings_updated', 'Tenant', $tenant->id);

        return response()->json(['workspace' => $tenant->fresh()]);
    }

    public function chatWithAgent(Request $request, int $agentId): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:8000'],
            'session_uuid' => ['nullable', 'string'],
        ]);

        $tenantId = $this->tenantContext->id();
        $agent = Agent::with('aiModel.provider')
            ->where('id', $agentId)
            ->where(fn ($q) => $q->where('tenant_id', $tenantId)->orWhere('is_platform_agent', true))
            ->firstOrFail();

        $model = $agent->aiModel ?? AiModel::with('provider')->where('is_active', true)->where('is_default', true)->first();

        $session = ! empty($validated['session_uuid'])
            ? AgentSession::where('uuid', $validated['session_uuid'])->first()
            : null;

        if (! $session) {
            $session = AgentSession::create([
                'tenant_id' => $tenantId,
                'agent_id' => $agent->id,
                'user_id' => $request->user()->id,
                'title' => substr($validated['message'], 0, 80),
                'messages' => [],
                'status' => 'active',
            ]);
        }

        $messages = $session->messages ?? [];
        $messages[] = ['role' => 'user', 'content' => $validated['message'], 'timestamp' => now()->toIso8601String()];

        try {
            if (! $model) {
                throw new \RuntimeException('No active AI model is configured.');
            }

            $aiResponse = $this->gateway->execute(
                model: $model,
                request: new AiRequest(
                    modelKey: $model->model_key,
                    messages: array_map(fn ($m) => ['role' => $m['role'], 'content' => $m['content']], $messages),
                    systemPrompt: trim($agent->system_instructions . "\n" . ($agent->operational_instructions ?? '')),
                    maxTokens: (int) ($agent->execution_limits['max_tokens'] ?? 2048),
                ),
                tenantId: $tenantId,
                userId: $request->user()->id,
                agentId: $agent->id,
            );

            $replyText = $aiResponse->content;
            $tokens = $aiResponse->totalTokens;
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'session_uuid' => $session->uuid,
            ], 422);
        }

        $messages[] = ['role' => 'assistant', 'content' => $replyText, 'timestamp' => now()->toIso8601String()];
        $session->update([
            'messages' => $messages,
            'total_tokens' => $session->total_tokens + $tokens,
        ]);

        return response()->json([
            'session_uuid' => $session->uuid,
            'reply' => $replyText,
            'tokens' => $tokens,
            'messages' => $messages,
        ]);
    }
}
