<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class WorkflowExecution extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'uuid',
        'idempotency_key',
        'tenant_id',
        'workflow_id',
        'triggered_by_user_id',
        'trigger_type',
        'status',
        'input_payload',
        'context_state',
        'step_logs',
        'retry_count',
        'max_retries',
        'started_at',
        'completed_at',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'input_payload' => 'array',
            'context_state' => 'array',
            'step_logs' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (WorkflowExecution $exec) {
            if (empty($exec->uuid)) {
                $exec->uuid = (string) Str::uuid();
            }
        });
    }

    public function workflow(): BelongsTo
    {
        return $this->belongsTo(Workflow::class);
    }
}
