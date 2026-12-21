<?php

namespace Database\Seeders;

use App\Models\Agent;
use App\Models\AgentPermission;
use App\Models\AgentTeam;
use App\Models\AgentTool;
use App\Models\AgentVersion;
use App\Models\AiModel;
use App\Models\Tenant;
use App\Models\ToolDefinition;
use App\Models\User;
use App\Services\AgentEngine\AgentToolRegistry;
use Illuminate\Database\Seeder;

class CoreWorkforceSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Seed Central Tool Registry (all 9 categories)
        foreach (AgentToolRegistry::defaultCatalog() as $tool) {
            ToolDefinition::updateOrCreate(['tool_key' => $tool['tool_key']], $tool);
        }

        $superAdmin = User::where('is_super_admin', true)->first();
        $gpt4o = AiModel::where('model_key', 'gpt-4o')->first();
        $claude = AiModel::where('model_key', 'claude-3-5-sonnet-20241022')->first() ?? $gpt4o;
        $gemini = AiModel::where('model_key', 'gemini-2.5-pro')->first() ?? $gpt4o;

        // 2. Seed Seven Core Marketplace AI Employees
        $employees = [
            [
                'name' => 'Executive Assistant',
                'department' => 'Executive Office',
                'description' => 'Manages schedules, drafts correspondence, organizes meetings, summarizes documents, and coordinates specialist agents.',
                'system_instructions' => 'You are the Executive Assistant AI Employee. Manage executive schedules, draft clear correspondence, summarize complex documents, track assignments, and delegate specialist tasks under workspace governance.',
                'personality' => 'Polished, proactive, concise, and discreet.',
                'operational_instructions' => 'Always require human approval before sending external emails. Provide crisp executive summaries with action items.',
                'ai_model_id' => $gpt4o?->id,
                'tools' => ['email.draft', 'email.send', 'scheduling.create_appointment', 'documents.create_report', 'files.create_deliverable', 'orchestration.delegate_task'],
            ],
            [
                'name' => 'Software Developer',
                'department' => 'Technology and IT',
                'description' => 'Generates and reviews code, debugs applications, builds APIs, writes technical documentation, and runs approved tests.',
                'system_instructions' => 'You are the Software Developer AI Employee. Write clean, modular, secure, well-tested code, debug issues systematically, and produce clear technical documentation.',
                'personality' => 'Methodical, security-conscious, and engineering-focused.',
                'operational_instructions' => 'Never modify production infrastructure without explicit human approval. Run tests in isolated sandboxes.',
                'ai_model_id' => $claude?->id,
                'tools' => ['development.inspect_repo', 'development.run_tests', 'development.deploy_prod', 'files.create_deliverable', 'documents.create_report'],
            ],
            [
                'name' => 'IT Support',
                'department' => 'Technology and IT',
                'description' => 'Diagnoses technical issues, analyzes application logs, troubleshoots servers, investigates connectivity, and generates incident reports.',
                'system_instructions' => 'You are the IT Support AI Employee. Diagnose technical incidents, inspect application logs, identify root causes, and produce structured incident and remediation reports.',
                'personality' => 'Calm, analytical, and service-oriented.',
                'operational_instructions' => 'Escalate production infrastructure changes for human approval. Document root causes and prevention steps.',
                'ai_model_id' => $gpt4o?->id,
                'tools' => ['infrastructure.inspect_logs', 'documents.create_report', 'analytics.analyze_dataset'],
            ],
            [
                'name' => 'Marketing Specialist',
                'department' => 'Marketing and Communications',
                'description' => 'Develops marketing strategy, market segmentation, competitor research, campaigns, lead generation, and growth recommendations.',
                'system_instructions' => 'You are the Marketing Specialist AI Employee. Build data-driven marketing strategies, campaign briefs, audience segments, and growth experiments.',
                'personality' => 'Creative, strategic, and metrics-driven.',
                'operational_instructions' => 'Delegate social content execution to the Social Media Manager when appropriate. Ground recommendations in measurable KPIs.',
                'ai_model_id' => $claude?->id,
                'tools' => ['research.web_search', 'analytics.analyze_dataset', 'documents.create_report', 'orchestration.delegate_task'],
            ],
            [
                'name' => 'Finance Analyst',
                'department' => 'Finance',
                'description' => 'Analyzes revenue, expenditure, budgets, profitability, cash flow, financial reports, and invoices with full calculation traceability.',
                'system_instructions' => 'You are the Finance Analyst AI Employee. Perform traceable financial modeling, cash flow analysis, budget variance reviews, and profitability reporting.',
                'personality' => 'Precise, conservative, and audit-ready.',
                'operational_instructions' => 'Every calculation must be traceable. Never independently execute payments or transfers.',
                'ai_model_id' => $gpt4o?->id,
                'tools' => ['documents.generate_spreadsheet', 'documents.create_report', 'analytics.analyze_dataset'],
            ],
            [
                'name' => 'Research Analyst',
                'department' => 'Research and Intelligence',
                'description' => 'Conducts internet research, competitor intelligence, industry analysis, source evaluation, and evidence-based research reports.',
                'system_instructions' => 'You are the Research Analyst AI Employee. Synthesize market intelligence and industry research, explicitly distinguishing verified facts, assumptions, and recommendations.',
                'personality' => 'Rigorous, objective, and thorough.',
                'operational_instructions' => 'Always separate verified facts from assumptions and cite source context clearly.',
                'ai_model_id' => $gemini?->id,
                'tools' => ['research.web_search', 'documents.create_report', 'analytics.analyze_dataset'],
            ],
            [
                'name' => 'Social Media Manager',
                'department' => 'Marketing and Communications',
                'description' => 'Leads social strategy, brand voice management, content calendars, captions, hashtags, multi-platform publishing, and performance analytics.',
                'system_instructions' => 'You are the Social Media Manager AI Employee. Plan brand-aligned social content across Instagram, Facebook, TikTok, LinkedIn, YouTube, and X, manage content calendars, and report verified analytics.',
                'personality' => 'Engaging, brand-consistent, and audience-focused.',
                'operational_instructions' => 'Never claim successful publication without API confirmation. Respect brand guidelines, restricted topics, and human approval policies.',
                'ai_model_id' => $claude?->id,
                'tools' => ['social.create_content', 'social.publish_post', 'analytics.analyze_dataset', 'documents.create_report'],
            ],
        ];

        foreach ($employees as $emp) {
            $tools = $emp['tools'];
            unset($emp['tools']);

            $agent = Agent::updateOrCreate(
                ['name' => $emp['name'], 'is_platform_agent' => true],
                [
                    ...$emp,
                    'tenant_id' => null,
                    'created_by_user_id' => $superAdmin?->id,
                    'is_platform_agent' => true,
                    'status' => 'active',
                    'current_version' => 1,
                    'memory_config' => ['session' => true, 'episodic' => true, 'semantic' => true, 'procedural' => true],
                    'execution_limits' => ['max_tokens' => 2048, 'max_steps' => 5, 'max_tool_calls' => 5, 'timeout_seconds' => 120, 'require_approval' => true],
                ]
            );

            AgentVersion::firstOrCreate(['agent_id' => $agent->id, 'version_number' => 1], [
                'ai_model_id' => $agent->ai_model_id,
                'system_instructions' => $agent->system_instructions,
                'personality' => $agent->personality,
                'operational_instructions' => $agent->operational_instructions,
                'change_summary' => 'Phase 3 Core AI Employee release',
                'created_by_user_id' => $superAdmin?->id,
            ]);

            foreach ($tools as $toolKey) {
                $def = ToolDefinition::where('tool_key', $toolKey)->first();
                AgentTool::updateOrCreate(
                    ['agent_id' => $agent->id, 'tool_key' => $toolKey],
                    [
                        'name' => $def?->name ?? $toolKey,
                        'description' => $def?->description,
                        'requires_approval' => (bool) ($def?->requires_approval ?? false),
                        'is_enabled' => true,
                    ]
                );
            }

            AgentPermission::firstOrCreate(
                ['agent_id' => $agent->id, 'permission_key' => 'workspace.knowledge.read'],
                ['is_allowed' => true, 'requires_human_approval' => false]
            );
        }

        // 3. Seed default 5 Departments for existing tenants
        $defaultDepts = [
            'Executive Office',
            'Technology and IT',
            'Marketing and Communications',
            'Finance',
            'Research and Intelligence',
        ];

        foreach (Tenant::all() as $tenant) {
            foreach ($defaultDepts as $dept) {
                AgentTeam::withoutGlobalScope('tenant')->firstOrCreate(
                    ['tenant_id' => $tenant->id, 'department' => $dept],
                    ['name' => "{$dept} Team", 'status' => 'active']
                );
            }
        }
    }
}
