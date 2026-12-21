<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class AutonomousExecutionPlan extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'created_by_user_id',
        'objective',
        'mode',
        'status',
        'subtasks',
        'budget_limits',
        'execution_report',
        'credits_consumed',
        'started_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'subtasks' => 'array',
            'budget_limits' => 'array',
            'execution_report' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (AutonomousExecutionPlan $plan) {
            if (empty($plan->uuid)) {
                $plan->uuid = (string) Str::uuid();
            }
        });
    }
}
