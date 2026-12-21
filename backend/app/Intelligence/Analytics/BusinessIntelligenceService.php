<?php

namespace App\Intelligence\Analytics;

use App\Knowledge\Services\HybridRetrievalService;
use App\Models\BusinessEntity;
use App\Models\ExecutionRecord;
use App\Models\Task;

class BusinessIntelligenceService
{
    public function __construct(private readonly HybridRetrievalService $retrieval) {}

    /**
     * Answer a business intelligence query strictly grounded in actual tenant records.
     * Never fabricates financial figures or trends; explicitly flags missing data.
     */
    public function query(int $tenantId, string $question): array
    {
        $totalTasks = Task::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->count();
        $completedTasks = Task::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->where('status', 'completed')->count();
        $failedTasks = Task::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->where('status', 'failed')->count();
        $creditsUsed = (int) ExecutionRecord::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->sum('credits_used');
        $entityCount = BusinessEntity::withoutGlobalScope('tenant')->where('tenant_id', $tenantId)->count();

        $citations = $this->retrieval->search($tenantId, $question, null, null, null, 3)->all();

        $missingData = [];
        if (empty($citations)) {
            $missingData[] = 'No indexed business knowledge documents matched this query.';
        }

        return [
            'question' => $question,
            'grounded_metrics' => [
                'total_tasks' => $totalTasks,
                'completed_tasks' => $completedTasks,
                'failed_tasks' => $failedTasks,
                'credits_consumed' => $creditsUsed,
                'tracked_business_entities' => $entityCount,
            ],
            'citations' => $citations,
            'missing_data_notices' => $missingData,
            'data_integrity' => 'verified_workspace_records_only',
        ];
    }
}
