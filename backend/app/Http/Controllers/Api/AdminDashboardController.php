<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Agent;
use App\Models\AgentVersion;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AuditLog;
use App\Models\CreditTransaction;
use App\Models\ExecutionRecord;
use App\Models\PlatformSetting;
use App\Models\ProviderCredential;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AiGateway\ProviderHealthService;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminDashboardController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function overview(): JsonResponse
    {
        $activeSubscriptions = Subscription::withoutGlobalScope('tenant')->where('status', 'active');

        return response()->json([
            'metrics' => [
                'total_users' => User::count(),
                'total_businesses' => Tenant::count(),
                'active_subscriptions' => (clone $activeSubscriptions)->count(),
                'subscription_revenue' => (float) (clone $activeSubscriptions)->sum('amount'),
                'total_agents' => Agent::count(),
                'platform_agents' => Agent::where('is_platform_agent', true)->count(),
                'total_executions' => ExecutionRecord::withoutGlobalScope('tenant')->count(),
                'total_credits_consumed' => abs((int) CreditTransaction::withoutGlobalScope('tenant')->where('type', 'usage')->sum('amount')),
            ],
            'providers' => AiProvider::withCount('models')->orderBy('priority')->get(),
            'recent_logs' => AuditLog::with(['user:id,name,email', 'tenant:id,name'])->latest('created_at')->limit(15)->get(),
        ]);
    }

    public function businesses(): JsonResponse
    {
        $tenants = Tenant::with(['owner:id,name,email', 'activeSubscription.plan', 'creditWallet'])
            ->withCount(['memberships', 'agents', 'tasks'])
            ->latest()
            ->get();

        return response()->json(['businesses' => $tenants]);
    }

    public function users(): JsonResponse
    {
        $users = User::withCount('memberships')->latest()->get([
            'id', 'name', 'email', 'is_super_admin', 'status', 'last_login_at', 'created_at',
        ]);

        return response()->json(['users' => $users]);
    }

    public function subscriptions(): JsonResponse
    {
        $subscriptions = Subscription::withoutGlobalScope('tenant')
            ->with(['tenant:id,name,slug', 'plan:id,name,slug'])
            ->latest()
            ->get();

        $plans = SubscriptionPlan::orderBy('sort_order')->get();

        return response()->json([
            'subscriptions' => $subscriptions,
            'plans' => $plans,
        ]);
    }

    public function providers(): JsonResponse
    {
        $providers = AiProvider::with(['models', 'credentials' => fn ($q) => $q->where('mode', 'platform')])
            ->orderBy('priority')
            ->get();

        return response()->json(['providers' => $providers]);
    }

    public function storePlatformCredential(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ai_provider_id' => ['required', 'integer', 'exists:ai_providers,id'],
            'label' => ['nullable', 'string', 'max:100'],
            'api_key' => ['required', 'string', 'min:8'],
        ]);

        $credential = ProviderCredential::updateOrCreate(
            [
                'tenant_id' => null,
                'ai_provider_id' => $validated['ai_provider_id'],
                'mode' => 'platform',
            ],
            [
                'label' => $validated['label'] ?? 'Platform Managed Key',
                'encrypted_api_key' => $validated['api_key'],
                'key_hint' => '...' . substr($validated['api_key'], -4),
                'is_active' => true,
            ]
        );

        $this->audit->log('admin.platform_credential_saved', 'ProviderCredential', $credential->id, [
            'ai_provider_id' => $validated['ai_provider_id'],
        ]);

        return response()->json(['credential' => $credential->load('provider:id,name,slug')], 201);
    }

    public function storeModel(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ai_provider_id' => ['required', 'integer', 'exists:ai_providers,id'],
            'model_key' => ['required', 'string', 'max:128'],
            'display_name' => ['required', 'string', 'max:128'],
            'context_window' => ['nullable', 'integer'],
            'credits_per_1k_tokens' => ['nullable', 'integer', 'min:1'],
            'capabilities' => ['nullable', 'array'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $model = AiModel::create($validated);
        $this->audit->log('admin.model_created', 'AiModel', $model->id, ['model_key' => $model->model_key]);

        return response()->json(['model' => $model->load('provider')], 201);
    }

    public function storePlatformAgent(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'department' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string'],
            'system_instructions' => ['required', 'string'],
            'personality' => ['nullable', 'string'],
            'operational_instructions' => ['nullable', 'string'],
            'ai_model_id' => ['nullable', 'integer', 'exists:ai_models,id'],
        ]);

        $agent = Agent::create([
            ...$validated,
            'tenant_id' => null,
            'created_by_user_id' => $request->user()->id,
            'is_platform_agent' => true,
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
            'change_summary' => 'Platform agent created',
            'created_by_user_id' => $request->user()->id,
        ]);

        $this->audit->log('admin.platform_agent_created', 'Agent', $agent->id, ['name' => $agent->name]);

        return response()->json(['agent' => $agent], 201);
    }

    public function auditLogs(): JsonResponse
    {
        $logs = AuditLog::with(['user:id,name,email', 'tenant:id,name'])
            ->latest('created_at')
            ->limit(100)
            ->get();

        return response()->json(['logs' => $logs]);
    }

    public function settings(): JsonResponse
    {
        return response()->json(['settings' => PlatformSetting::all()]);
    }

    public function updateSetting(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'key' => ['required', 'string', 'max:100'],
            'value' => ['required'],
            'group' => ['nullable', 'string', 'max:64'],
        ]);

        $setting = PlatformSetting::updateOrCreate(
            ['key' => $validated['key']],
            ['value' => $validated['value'], 'group' => $validated['group'] ?? 'general']
        );

        $this->audit->log('admin.setting_updated', 'PlatformSetting', $setting->id, ['key' => $setting->key]);

        return response()->json(['setting' => $setting]);
    }

    public function healthCheckProvider(int $providerId, ProviderHealthService $healthService): JsonResponse
    {
        $provider = AiProvider::findOrFail($providerId);
        $result = $healthService->checkProvider($provider);

        $this->audit->log('admin.provider_health_checked', 'AiProvider', $provider->id, $result);

        return response()->json(['health' => $result]);
    }
}
