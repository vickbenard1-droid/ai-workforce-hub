<?php

namespace App\Services\Workflow;

use Illuminate\Support\Arr;

/**
 * Safe backend-only workflow condition evaluator.
 * Never executes arbitrary PHP or JavaScript.
 */
class ConditionEvaluator
{
    public function evaluateGroup(array $group, array $context): bool
    {
        $logic = strtoupper($group['logic'] ?? 'AND');
        $rules = $group['rules'] ?? [];

        if (empty($rules)) {
            return true;
        }

        foreach ($rules as $rule) {
            $passed = $this->evaluateRule($rule, $context);
            if ($logic === 'AND' && ! $passed) {
                return false;
            }
            if ($logic === 'OR' && $passed) {
                return true;
            }
        }

        return $logic === 'AND';
    }

    public function evaluateRule(array $rule, array $context): bool
    {
        $field = (string) ($rule['field'] ?? '');
        $operator = (string) ($rule['operator'] ?? 'equals');
        $expected = $rule['value'] ?? null;
        $actual = Arr::get($context, $field);

        return match ($operator) {
            'equals' => $actual == $expected,
            'not_equals' => $actual != $expected,
            'contains' => is_string($actual) && str_contains(strtolower($actual), strtolower((string) $expected)),
            'gt' => is_numeric($actual) && is_numeric($expected) && (float) $actual > (float) $expected,
            'gte' => is_numeric($actual) && is_numeric($expected) && (float) $actual >= (float) $expected,
            'lt' => is_numeric($actual) && is_numeric($expected) && (float) $actual < (float) $expected,
            'lte' => is_numeric($actual) && is_numeric($expected) && (float) $actual <= (float) $expected,
            'in' => is_array($expected) && in_array($actual, $expected, false),
            'not_empty' => ! empty($actual),
            default => false,
        };
    }
}
