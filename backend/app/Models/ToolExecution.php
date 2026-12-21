<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ToolExecution extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'uuid',
        'idempotency_key',
        'tenant_id',
        'agent_id',
        'task_id',
        'user_id',
        'tool_key',
        'status',
        'input_payload',
        'output_payload',
        'error_message',
        'duration_ms',
        'attempts',
    ];

    protected function casts(): array
    {
        return [
            'input_payload' => 'array',
            'output_payload' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ToolExecution $exec) {
            if (empty($exec->uuid)) {
                $exec->uuid = (string) Str::uuid();
            }
        });
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
