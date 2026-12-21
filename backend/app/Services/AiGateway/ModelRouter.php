<?php

namespace App\Services\AiGateway;

use App\Models\Agent;
use App\Models\AiModel;
use App\Models\Tenant;
use Illuminate\Support\Collection;
use RuntimeException;

class ModelRouter
{
    /**
     * Select the optimal AI model using automatic or manual routing criteria.
     *
     * @param array{
     *   mode?: 'auto'|'manual',
     *   manual_model_id?: int|null,
     *   agent?: Agent|null,
     *   tenant?: Tenant|null,
     *   task_type?: string|null,
     *   required_capabilities?: array<string>,
     *   preferred_provider_slug?: string|null,
     *   max_credits_per_1k?: int|null,
     * } $criteria
     */
    public function select(array $criteria = []): AiModel
    {
        $mode = $criteria['mode'] ?? 'auto';
        $requiredCapabilities = $criteria['required_capabilities'] ?? [];

        // 1. Manual selection
        if ($mode === 'manual' && ! empty($criteria['manual_model_id'])) {
            $manual = AiModel::with('provider')
                ->where('id', $criteria['manual_model_id'])
                ->where('is_active', true)
                ->first();

            if (! $manual || ! $manual->provider || ! $manual->provider->is_platform_enabled || $manual->provider->status === 'offline') {
                throw new RuntimeException('Selected manual model or its provider is unavailable.');
            }

            foreach ($requiredCapabilities as $cap) {
                if (! $manual->supportsCapability($cap)) {
                    throw new RuntimeException("Selected model [{$manual->display_name}] does not support required capability [{$cap}].");
                }
            }

            return $manual;
        }

        // 2. Gather all active, available candidate models
        /** @var Collection<int, AiModel> $candidates */
        $candidates = AiModel::with('provider')
            ->where('is_active', true)
            ->whereHas('provider', fn ($q) => $q->where('is_platform_enabled', true)->whereIn('status', ['active', 'degraded']))
            ->get();

        // Filter by required capabilities
        if (! empty($requiredCapabilities)) {
            $candidates = $candidates->filter(function (AiModel $model) use ($requiredCapabilities) {
                foreach ($requiredCapabilities as $cap) {
                    if (! $model->supportsCapability($cap)) {
                        return false;
                    }
                }
                return true;
            });
        }

        // Filter by cost constraint
        if (isset($criteria['max_credits_per_1k']) && $criteria['max_credits_per_1k'] !== null) {
            $maxCredits = (int) $criteria['max_credits_per_1k'];
            $costFiltered = $candidates->filter(fn (AiModel $m) => $m->credits_per_1k_tokens <= $maxCredits);
            if ($costFiltered->isNotEmpty()) {
                $candidates = $costFiltered;
            }
        }

        // Subscription entitlement constraint: Starter plan caps automatic routing to <= 2 credits/1k unless explicitly configured
        $tenant = $criteria['tenant'] ?? null;
        $planSlug = $tenant?->activeSubscription?->plan?->slug;
        if ($planSlug === 'starter' && empty($criteria['preferred_provider_slug'])) {
            $starterFriendly = $candidates->filter(fn (AiModel $m) => $m->credits_per_1k_tokens <= 2);
            if ($starterFriendly->isNotEmpty()) {
                $candidates = $starterFriendly;
            }
        }

        if ($candidates->isEmpty()) {
            throw new RuntimeException('No active AI models match the routing requirements.');
        }

        // 3. Score candidates by agent preference, user preference, task type, provider status & priority
        /** @var Agent|null $agent */
        $agent = $criteria['agent'] ?? null;
        $preferredSlug = $criteria['preferred_provider_slug'] ?? null;
        $taskType = $criteria['task_type'] ?? 'general';

        $scored = $candidates->sortByDesc(function (AiModel $model) use ($agent, $preferredSlug, $taskType) {
            $score = 0;

            if ($agent && $agent->ai_model_id === $model->id) {
                $score += 50;
            }
            if ($preferredSlug && $model->provider?->slug === $preferredSlug) {
                $score += 40;
            }
            if ($model->provider?->status === 'active') {
                $score += 30;
            }
            if ($model->is_default) {
                $score += 10;
            }

            // Task-type heuristics
            if ($taskType === 'fast' || $taskType === 'cost_optimized') {
                $score += max(0, 20 - ($model->credits_per_1k_tokens * 5));
            } elseif ($taskType === 'long_context') {
                $score += (int) min(30, $model->context_window / 50000);
            } elseif ($taskType === 'coding' || $taskType === 'analysis') {
                if ($model->supportsCapability('tools')) {
                    $score += 10;
                }
            }

            // Lower provider priority number = higher preference
            $score += max(0, 20 - (int) (($model->provider?->priority ?? 100) / 10));

            return $score;
        });

        return $scored->first();
    }
}
