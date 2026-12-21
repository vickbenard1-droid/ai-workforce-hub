<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class EvaluationRun extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'uuid', 'tenant_id', 'agent_evaluation_id', 'agent_id', 'agent_version',
        'total_cases', 'passed_cases', 'score_percentage', 'regression_detected',
        'case_results', 'status',
    ];

    protected function casts(): array
    {
        return [
            'score_percentage' => 'decimal:2',
            'regression_detected' => 'boolean',
            'case_results' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (EvaluationRun $run) {
            if (empty($run->uuid)) {
                $run->uuid = (string) Str::uuid();
            }
        });
    }

    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(AgentEvaluation::class, 'agent_evaluation_id');
    }
}
