<?php

namespace App\Entitlements\Services;

use App\Models\Agent;
use App\Models\AgentTeam;
use App\Models\Integration;
use App\Models\SubscriptionPlan;
use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Models\Workflow;

class PlanEntitlementService
{
    public function checkLimit(Tenant $tenant, string $feature): array
    {
        $subscription = $tenant->activeSubscription()->with('plan')->first();
        $plan = $subscription?->plan ?? SubscriptionPlan::where('slug', 'starter')->first();

        if (! $plan) {
            return ['allowed' => true, 'feature' => $feature];
        }

        $current = match ($feature) {
            'agents' => Agent::where('tenant_id', $tenant->id)->count(),
            'team_members' => TenantMembership::where('tenant_id', $tenant->id)->count(),
            'workflows' => Workflow::withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->count(),
            'integrations' => Integration::withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->where('status', 'connected')->count(),
            'departments' => AgentTeam::withoutGlobalScope('tenant')->where('tenant_id', $tenant->id)->count(),
            default => 0,
        };

        $limit = match ($feature) {
            'agents' => (int) $plan->max_agents,
            'team_members' => (int) $plan->max_team_members,
            'workflows' => (int) ($plan->max_workflows ?? 5),
            'integrations' => (int) ($plan->max_integrations ?? 3),
            'departments' => (int) ($plan->max_departments ?? 3),
            default => PHP_INT_MAX,
        };

        $allowed = $current < $limit;

        return [
            'allowed' => $allowed,
            'feature' => $feature,
            'plan' => $plan->name,
            'current_usage' => $current,
            'limit' => $limit,
            'upgrade_required' => ! $allowed,
            'message' => $allowed
                ? 'Within plan entitlement.'
                : "Plan limit reached for {$feature} ({$current}/{$limit}) on {$plan->name}. Upgrade your subscription to increase this limit.",
        ];
    }

    public function canUseFeature(Tenant $tenant, string $booleanFeature): bool
    {
        $plan = $tenant->activeSubscription?->plan;
        if (! $plan) {
            return false;
        }

        return match ($booleanFeature) {
            'byok' => (bool) $plan->allow_byok,
            'custom_agents' => (bool) $plan->allow_custom_agents,
            'api_access' => (bool) ($plan->api_access ?? false),
            default => false,
        };
    }
}
