<?php

namespace Database\Seeders;

use App\Models\Agent;
use App\Models\AgentVersion;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\ApprovalRequest;
use App\Models\CreditTransaction;
use App\Models\CreditWallet;
use App\Models\KnowledgeDocument;
use App\Models\Permission;
use App\Models\PlatformSetting;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\Task;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Roles & Permissions
        $roles = [
            ['name' => 'super_admin', 'display_name' => 'Super Administrator', 'scope' => 'platform', 'description' => 'Full platform administration'],
            ['name' => 'owner', 'display_name' => 'Workspace Owner', 'scope' => 'tenant', 'description' => 'Full business workspace ownership'],
            ['name' => 'admin', 'display_name' => 'Workspace Admin', 'scope' => 'tenant', 'description' => 'Manage agents, team, and integrations'],
            ['name' => 'manager', 'display_name' => 'Operations Manager', 'scope' => 'tenant', 'description' => 'Manage tasks, workflows, and approvals'],
            ['name' => 'member', 'display_name' => 'Team Member', 'scope' => 'tenant', 'description' => 'Operate agents and create tasks'],
            ['name' => 'viewer', 'display_name' => 'Viewer', 'scope' => 'tenant', 'description' => 'Read-only workspace access'],
        ];

        $roleMap = [];
        foreach ($roles as $r) {
            $roleMap[$r['name']] = Role::firstOrCreate(['name' => $r['name']], $r);
        }

        $permissions = [
            ['name' => 'agents.manage', 'group' => 'agents', 'description' => 'Create and update agents'],
            ['name' => 'tasks.manage', 'group' => 'orchestration', 'description' => 'Create and manage tasks'],
            ['name' => 'approvals.review', 'group' => 'orchestration', 'description' => 'Approve or reject agent actions'],
            ['name' => 'billing.manage', 'group' => 'billing', 'description' => 'Manage subscriptions and credits'],
            ['name' => 'team.manage', 'group' => 'team', 'description' => 'Invite and manage team members'],
            ['name' => 'providers.manage', 'group' => 'ai', 'description' => 'Configure BYOK AI credentials'],
        ];

        $permIds = [];
        foreach ($permissions as $p) {
            $perm = Permission::firstOrCreate(['name' => $p['name']], $p);
            $permIds[$p['name']] = $perm->id;
        }

        $roleMap['owner']->permissions()->sync(array_values($permIds));
        $roleMap['admin']->permissions()->sync([$permIds['agents.manage'], $permIds['tasks.manage'], $permIds['approvals.review'], $permIds['team.manage'], $permIds['providers.manage']]);
        $roleMap['manager']->permissions()->sync([$permIds['tasks.manage'], $permIds['approvals.review']]);
        $roleMap['member']->permissions()->sync([$permIds['tasks.manage']]);

        // 2. Subscription Plans
        $starter = SubscriptionPlan::firstOrCreate(['slug' => 'starter'], [
            'name' => 'Starter',
            'description' => 'For small teams deploying their first AI workforce.',
            'monthly_price' => 49.00,
            'annual_price' => 490.00,
            'currency' => 'USD',
            'monthly_credits' => 5000,
            'max_agents' => 5,
            'max_team_members' => 5,
            'allow_byok' => false,
            'allow_custom_agents' => true,
            'features' => ['5 AI Agents', '5 Team Members', '5,000 Monthly Credits', 'Platform-Managed Models'],
            'sort_order' => 1,
        ]);

        $pro = SubscriptionPlan::firstOrCreate(['slug' => 'pro'], [
            'name' => 'Professional',
            'description' => 'For growing businesses running multi-department AI agents.',
            'monthly_price' => 149.00,
            'annual_price' => 1490.00,
            'currency' => 'USD',
            'monthly_credits' => 25000,
            'max_agents' => 25,
            'max_team_members' => 20,
            'allow_byok' => true,
            'allow_custom_agents' => true,
            'features' => ['25 AI Agents', '20 Team Members', '25,000 Monthly Credits', 'BYOK API Keys', 'Human-in-the-Loop Approvals'],
            'sort_order' => 2,
        ]);

        SubscriptionPlan::firstOrCreate(['slug' => 'enterprise'], [
            'name' => 'Enterprise',
            'description' => 'Dedicated scale, custom SLAs, and unlimited workforce orchestration.',
            'monthly_price' => 499.00,
            'annual_price' => 4990.00,
            'currency' => 'USD',
            'monthly_credits' => 100000,
            'max_agents' => 200,
            'max_team_members' => 200,
            'allow_byok' => true,
            'allow_custom_agents' => true,
            'features' => ['200 AI Agents', '200 Team Members', '100,000 Monthly Credits', 'BYOK + Dedicated Fallback', 'Audit & Compliance Suite'],
            'sort_order' => 3,
        ]);

        // 3. AI Providers & Models
        $openai = AiProvider::firstOrCreate(['slug' => 'openai'], [
            'name' => 'OpenAI',
            'driver' => 'openai',
            'base_url' => 'https://api.openai.com/v1',
            'status' => 'active',
            'supports_streaming' => true,
            'supports_tools' => true,
            'is_platform_enabled' => true,
            'priority' => 10,
        ]);

        $anthropic = AiProvider::firstOrCreate(['slug' => 'anthropic'], [
            'name' => 'Anthropic Claude',
            'driver' => 'anthropic',
            'base_url' => 'https://api.anthropic.com/v1',
            'status' => 'active',
            'supports_streaming' => true,
            'supports_tools' => true,
            'is_platform_enabled' => true,
            'priority' => 20,
        ]);

        $gemini = AiProvider::firstOrCreate(['slug' => 'gemini'], [
            'name' => 'Google Gemini',
            'driver' => 'gemini',
            'base_url' => 'https://generativelanguage.googleapis.com/v1beta',
            'status' => 'active',
            'supports_streaming' => true,
            'supports_tools' => true,
            'is_platform_enabled' => true,
            'priority' => 30,
        ]);

        $hermes = AiProvider::firstOrCreate(['slug' => 'hermes'], [
            'name' => 'Hermes AI',
            'driver' => 'hermes',
            'base_url' => 'https://inference-api.nousresearch.com/v1',
            'status' => 'active',
            'supports_streaming' => true,
            'supports_tools' => true,
            'is_platform_enabled' => true,
            'priority' => 40,
        ]);

        $gpt4o = AiModel::firstOrCreate(['ai_provider_id' => $openai->id, 'model_key' => 'gpt-4o'], [
            'display_name' => 'GPT-4o',
            'context_window' => 128000,
            'max_output_tokens' => 4096,
            'input_cost_per_1k' => 0.0025,
            'output_cost_per_1k' => 0.0100,
            'credits_per_1k_tokens' => 2,
            'capabilities' => ['chat', 'streaming', 'tools', 'vision', 'json_mode'],
            'is_active' => true,
            'is_default' => true,
        ]);

        $claudeSonnet = AiModel::firstOrCreate(['ai_provider_id' => $anthropic->id, 'model_key' => 'claude-3-5-sonnet-20241022'], [
            'display_name' => 'Claude 3.5 Sonnet',
            'context_window' => 200000,
            'max_output_tokens' => 8192,
            'input_cost_per_1k' => 0.0030,
            'output_cost_per_1k' => 0.0150,
            'credits_per_1k_tokens' => 3,
            'capabilities' => ['chat', 'streaming', 'tools', 'vision'],
            'is_active' => true,
        ]);

        AiModel::firstOrCreate(['ai_provider_id' => $gemini->id, 'model_key' => 'gemini-2.5-pro'], [
            'display_name' => 'Gemini 2.5 Pro',
            'context_window' => 1000000,
            'max_output_tokens' => 8192,
            'input_cost_per_1k' => 0.00125,
            'output_cost_per_1k' => 0.0050,
            'credits_per_1k_tokens' => 2,
            'capabilities' => ['chat', 'streaming', 'tools', 'vision'],
            'is_active' => true,
        ]);

        AiModel::firstOrCreate(['ai_provider_id' => $hermes->id, 'model_key' => 'Hermes-3-Llama-3.1-70B'], [
            'display_name' => 'Hermes 3 (70B)',
            'context_window' => 131072,
            'max_output_tokens' => 4096,
            'input_cost_per_1k' => 0.0008,
            'output_cost_per_1k' => 0.0008,
            'credits_per_1k_tokens' => 1,
            'capabilities' => ['chat', 'streaming', 'tools'],
            'is_active' => true,
        ]);

        // 4. Super Administrator
        $superAdmin = User::firstOrCreate(['email' => 'admin@aiworkforcehub.com'], [
            'name' => 'Platform Super Admin',
            'password' => 'AdminPass123!',
            'is_super_admin' => true,
            'status' => 'active',
        ]);

        // 5. Platform Marketplace Agents
        $platformAgents = [
            [
                'name' => 'Executive Research Analyst',
                'department' => 'Strategy',
                'description' => 'Synthesizes market reports, competitive intelligence, and board briefs.',
                'system_instructions' => 'You are an executive research analyst. Deliver structured, cited, decision-ready business briefs.',
                'ai_model_id' => $gpt4o->id,
            ],
            [
                'name' => 'Customer Support Specialist',
                'department' => 'Support',
                'description' => 'Resolves tier-1 and tier-2 customer inquiries with empathy and precision.',
                'system_instructions' => 'You are a customer support specialist. Resolve issues politely and escalate billing or security exceptions.',
                'ai_model_id' => $claudeSonnet->id,
            ],
            [
                'name' => 'Finance & Compliance Reviewer',
                'department' => 'Finance',
                'description' => 'Audits invoices, expense policies, and regulatory compliance checklists.',
                'system_instructions' => 'You are a finance and compliance reviewer. Flag anomalies and require human approval for any financial action.',
                'ai_model_id' => $gpt4o->id,
            ],
        ];

        foreach ($platformAgents as $pa) {
            $agent = Agent::firstOrCreate(['name' => $pa['name'], 'is_platform_agent' => true], [
                ...$pa,
                'tenant_id' => null,
                'created_by_user_id' => $superAdmin->id,
                'is_platform_agent' => true,
                'status' => 'active',
                'current_version' => 1,
                'execution_limits' => ['max_tokens' => 2048, 'max_steps' => 5, 'timeout_seconds' => 120, 'require_approval' => true],
            ]);

            AgentVersion::firstOrCreate(['agent_id' => $agent->id, 'version_number' => 1], [
                'ai_model_id' => $agent->ai_model_id,
                'system_instructions' => $agent->system_instructions,
                'change_summary' => 'Initial platform release',
                'created_by_user_id' => $superAdmin->id,
            ]);
        }

        // 6. Two Isolated Test Businesses
        $this->seedTestBusiness(
            ownerName: 'Adaeze Okonkwo',
            ownerEmail: 'adaeze@acmefintech.com',
            businessName: 'Acme FinTech Ltd',
            industry: 'Financial Technology',
            plan: $pro,
            ownerRole: $roleMap['owner'],
            model: $gpt4o,
            agentName: 'Acme Risk & KYC Analyst',
            taskTitle: 'Review Q4 Merchant Onboarding Risk Queue',
            docTitle: 'Acme AML & KYC Compliance Playbook 2026'
        );

        $this->seedTestBusiness(
            ownerName: 'Dr. Liam Chen',
            ownerEmail: 'liam@novahealth.io',
            businessName: 'Nova Health Systems',
            industry: 'Healthcare',
            plan: $starter,
            ownerRole: $roleMap['owner'],
            model: $claudeSonnet,
            agentName: 'Nova Patient Operations Coordinator',
            taskTitle: 'Draft Outpatient Appointment Follow-up Protocol',
            docTitle: 'Nova Clinical Scheduling SOP'
        );

        // 7. Platform Settings
        PlatformSetting::firstOrCreate(['key' => 'platform.name'], ['value' => 'AI Workforce Hub', 'group' => 'general', 'is_public' => true]);
        PlatformSetting::firstOrCreate(['key' => 'security.require_approval_default'], ['value' => true, 'group' => 'security', 'is_public' => false]);

        // 8. Phase 3 Core AI Employees, Tool Registry & Departments
        $this->call(CoreWorkforceSeeder::class);

        // 9. Phase 4 Prebuilt Business Automation Workflow Templates
        $this->call(WorkflowTemplateSeeder::class);
    }

    private function seedTestBusiness(
        string $ownerName,
        string $ownerEmail,
        string $businessName,
        string $industry,
        SubscriptionPlan $plan,
        Role $ownerRole,
        AiModel $model,
        string $agentName,
        string $taskTitle,
        string $docTitle
    ): void {
        $owner = User::firstOrCreate(['email' => $ownerEmail], [
            'name' => $ownerName,
            'password' => 'Password123!',
            'status' => 'active',
        ]);

        $tenant = Tenant::firstOrCreate(['name' => $businessName], [
            'industry' => $industry,
            'status' => 'active',
            'owner_user_id' => $owner->id,
            'settings' => ['timezone' => 'UTC', 'require_approval_for_high_risk' => true],
        ]);

        TenantMembership::firstOrCreate(['tenant_id' => $tenant->id, 'user_id' => $owner->id], [
            'role_id' => $ownerRole->id,
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $wallet = CreditWallet::withoutGlobalScope('tenant')->firstOrCreate(['tenant_id' => $tenant->id], [
            'balance' => $plan->monthly_credits,
            'lifetime_credited' => $plan->monthly_credits,
            'lifetime_debited' => 0,
        ]);

        if (CreditTransaction::withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->count() === 0) {
            CreditTransaction::create([
                'tenant_id' => $tenant->id,
                'credit_wallet_id' => $wallet->id,
                'user_id' => $owner->id,
                'type' => 'grant',
                'amount' => $plan->monthly_credits,
                'balance_after' => $wallet->balance,
                'description' => "Initial {$plan->name} plan credit grant",
            ]);
        }

        Subscription::withoutGlobalScope('tenant')->firstOrCreate(['tenant_id' => $tenant->id, 'subscription_plan_id' => $plan->id], [
            'billing_cycle' => 'monthly',
            'status' => 'active',
            'payment_gateway' => 'stripe',
            'amount' => $plan->monthly_price,
            'currency' => $plan->currency,
            'current_period_start' => now(),
            'current_period_end' => now()->addMonth(),
        ]);

        $agent = Agent::firstOrCreate(['tenant_id' => $tenant->id, 'name' => $agentName], [
            'created_by_user_id' => $owner->id,
            'ai_model_id' => $model->id,
            'department' => 'Operations',
            'description' => "Dedicated specialist agent for {$businessName}.",
            'system_instructions' => "You are {$agentName} for {$businessName}. Operate strictly within tenant policies.",
            'is_platform_agent' => false,
            'status' => 'active',
            'current_version' => 1,
            'execution_limits' => ['max_tokens' => 2048, 'max_steps' => 5, 'timeout_seconds' => 120, 'require_approval' => true],
        ]);

        $task = Task::withoutGlobalScope('tenant')->firstOrCreate(['tenant_id' => $tenant->id, 'title' => $taskTitle], [
            'agent_id' => $agent->id,
            'created_by_user_id' => $owner->id,
            'description' => "Seeded operational task for {$businessName}.",
            'priority' => 'high',
            'status' => 'awaiting_approval',
            'requires_approval' => true,
        ]);

        ApprovalRequest::withoutGlobalScope('tenant')->firstOrCreate(['tenant_id' => $tenant->id, 'task_id' => $task->id], [
            'agent_id' => $agent->id,
            'requested_by_user_id' => $owner->id,
            'action_summary' => "Approve execution of: {$taskTitle}",
            'status' => 'pending',
        ]);

        KnowledgeDocument::withoutGlobalScope('tenant')->firstOrCreate(['tenant_id' => $tenant->id, 'title' => $docTitle], [
            'uploaded_by_user_id' => $owner->id,
            'content_excerpt' => "Confidential internal policy document belonging exclusively to {$businessName}.",
            'status' => 'ready',
        ]);
    }
}
