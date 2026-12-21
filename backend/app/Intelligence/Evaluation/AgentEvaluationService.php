<?php

namespace App\Intelligence\Evaluation;

use App\Models\Agent;
use App\Models\AgentEvaluation;
use App\Models\EvaluationRun;
use App\Models\ExecutionRecord;

class AgentEvaluationService
{
    /**
     * Execute deterministic evaluation cases against an agent/output callback and detect regressions.
     */
    public function runEvaluation(AgentEvaluation $evaluation, ?callable $responseProvider = null): EvaluationRun
    {
        $agent = $evaluation->agent_id ? Agent::find($evaluation->agent_id) : null;
        $cases = $evaluation->test_cases ?? [];
        $passed = 0;
        $results = [];

        foreach ($cases as $idx => $case) {
            $prompt = (string) ($case['prompt'] ?? '');
            $expectedKeywords = $case['expected_keywords'] ?? [];

            $output = $responseProvider
                ? (string) $responseProvider($prompt, $case)
                : (string) ($case['simulated_output'] ?? '');

            $lowerOutput = strtolower($output);
            $missing = [];
            foreach ($expectedKeywords as $kw) {
                if (! str_contains($lowerOutput, strtolower((string) $kw))) {
                    $missing[] = $kw;
                }
            }

            $isPass = empty($missing) && trim($output) !== '';
            if ($isPass) {
                $passed++;
            }

            $results[] = [
                'case_index' => $idx,
                'prompt' => $prompt,
                'passed' => $isPass,
                'missing_keywords' => $missing,
            ];
        }

        $total = count($cases);
        $score = $total > 0 ? round(($passed / $total) * 100, 2) : 0.0;

        // Detect regression against the most recent previous run
        $previousRun = EvaluationRun::withoutGlobalScope('tenant')
            ->where('agent_evaluation_id', $evaluation->id)
            ->latest()
            ->first();

        $regressionDetected = $previousRun !== null && $score < (float) $previousRun->score_percentage;

        return EvaluationRun::create([
            'tenant_id' => $evaluation->tenant_id,
            'agent_evaluation_id' => $evaluation->id,
            'agent_id' => $evaluation->agent_id,
            'agent_version' => $agent?->current_version ?? 1,
            'total_cases' => $total,
            'passed_cases' => $passed,
            'score_percentage' => $score,
            'regression_detected' => $regressionDetected,
            'case_results' => $results,
            'status' => 'completed',
        ]);
    }

    public function agentPerformance(int $tenantId, int $agentId): array
    {
        $records = ExecutionRecord::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where('agent_id', $agentId)
            ->get();

        $total = $records->count();
        $succeeded = $records->where('status', 'succeeded')->count();

        return [
            'agent_id' => $agentId,
            'total_executions' => $total,
            'successful_executions' => $succeeded,
            'failed_executions' => $records->where('status', 'failed')->count(),
            'success_rate' => $total > 0 ? round(($succeeded / $total) * 100, 2) : 0.0,
            'avg_latency_ms' => (int) round((float) $records->avg('latency_ms')),
            'total_credits_used' => (int) $records->sum('credits_used'),
            'evaluation_runs' => EvaluationRun::withoutGlobalScope('tenant')
                ->where('tenant_id', $tenantId)
                ->where('agent_id', $agentId)
                ->latest()
                ->limit(10)
                ->get(),
        ];
    }
}
