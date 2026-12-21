<?php

namespace App\Services\AgentEngine;

use App\Models\Agent;
use App\Models\ToolDefinition;
use Illuminate\Support\Collection;

class AgentToolRegistry
{
    public function allEnabled(): Collection
    {
        return ToolDefinition::where('is_enabled', true)->orderBy('category')->get();
    }

    public function find(string $toolKey): ?ToolDefinition
    {
        return ToolDefinition::where('tool_key', $toolKey)->where('is_enabled', true)->first();
    }

    public function isAssignedToAgent(Agent $agent, string $toolKey): bool
    {
        return $agent->tools()->where('tool_key', $toolKey)->where('is_enabled', true)->exists();
    }

    public function getOpenAiToolSchemasForAgent(Agent $agent): array
    {
        $assignedKeys = $agent->tools()->where('is_enabled', true)->pluck('tool_key')->all();
        if (empty($assignedKeys)) {
            return [];
        }

        return ToolDefinition::whereIn('tool_key', $assignedKeys)
            ->where('is_enabled', true)
            ->get()
            ->map(fn (ToolDefinition $t) => [
                'type' => 'function',
                'function' => [
                    'name' => $t->tool_key,
                    'description' => $t->description,
                    'parameters' => $t->input_schema ?: ['type' => 'object', 'properties' => (object) []],
                ],
            ])
            ->values()
            ->all();
    }

    /**
     * Default catalog of built-in tools across all 9 categories.
     */
    public static function defaultCatalog(): array
    {
        return [
            ['tool_key' => 'email.draft', 'name' => 'Draft Email', 'category' => 'communication', 'permission_level' => 'write', 'requires_approval' => false, 'description' => 'Draft a professional email for review.'],
            ['tool_key' => 'email.send', 'name' => 'Send External Email', 'category' => 'communication', 'permission_level' => 'execute', 'requires_approval' => true, 'description' => 'Send an external email (requires human approval).'],
            ['tool_key' => 'documents.create_report', 'name' => 'Create Report', 'category' => 'documents', 'permission_level' => 'write', 'requires_approval' => false, 'description' => 'Generate a structured markdown or PDF business report.'],
            ['tool_key' => 'documents.generate_spreadsheet', 'name' => 'Generate Spreadsheet', 'category' => 'documents', 'permission_level' => 'write', 'requires_approval' => false, 'description' => 'Generate structured financial or tabular spreadsheet data.'],
            ['tool_key' => 'research.web_search', 'name' => 'Web Research Search', 'category' => 'research', 'permission_level' => 'read', 'requires_approval' => false, 'description' => 'Search public web sources and summarize findings.'],
            ['tool_key' => 'development.inspect_repo', 'name' => 'Inspect Repository', 'category' => 'development', 'permission_level' => 'read', 'requires_approval' => false, 'description' => 'Inspect authorised GitHub repository structure and code.'],
            ['tool_key' => 'development.run_tests', 'name' => 'Run Approved Tests', 'category' => 'development', 'permission_level' => 'execute', 'requires_approval' => false, 'description' => 'Run approved test suites inside an isolated sandbox.'],
            ['tool_key' => 'development.deploy_prod', 'name' => 'Modify Production Infrastructure', 'category' => 'development', 'permission_level' => 'admin', 'requires_approval' => true, 'description' => 'Deploy or modify production infrastructure (requires human approval).'],
            ['tool_key' => 'files.create_deliverable', 'name' => 'Create Deliverable File', 'category' => 'files', 'permission_level' => 'write', 'requires_approval' => false, 'description' => 'Create and store a tenant-scoped deliverable file.'],
            ['tool_key' => 'scheduling.create_appointment', 'name' => 'Create Appointment', 'category' => 'scheduling', 'permission_level' => 'write', 'requires_approval' => false, 'description' => 'Schedule a meeting or reminder.'],
            ['tool_key' => 'social.create_content', 'name' => 'Create Social Content', 'category' => 'social_media', 'permission_level' => 'write', 'requires_approval' => false, 'description' => 'Draft social media captions, hashtags, and content calendar items.'],
            ['tool_key' => 'social.publish_post', 'name' => 'Publish Social Post', 'category' => 'social_media', 'permission_level' => 'execute', 'requires_approval' => true, 'description' => 'Publish content to an authorised social media account (requires approval).'],
            ['tool_key' => 'analytics.analyze_dataset', 'name' => 'Analyze Dataset', 'category' => 'analytics', 'permission_level' => 'read', 'requires_approval' => false, 'description' => 'Analyze business KPIs and datasets.'],
            ['tool_key' => 'infrastructure.inspect_logs', 'name' => 'Inspect Application Logs', 'category' => 'infrastructure', 'permission_level' => 'read', 'requires_approval' => false, 'description' => 'Review application logs and server health diagnostics.'],
            ['tool_key' => 'orchestration.delegate_task', 'name' => 'Delegate Task to Specialist Agent', 'category' => 'communication', 'permission_level' => 'execute', 'requires_approval' => false, 'description' => 'Delegate a bounded sub-task to another authorised workspace agent.'],
        ];
    }
}
