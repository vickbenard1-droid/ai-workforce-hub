<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AgentDelegation extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'uuid',
        'idempotency_key',
        'tenant_id',
        'from_agent_id',
        'to_agent_id',
        'parent_task_id',
        'delegated_task_id',
        'depth',
        'status',
        'instructions',
        'result_payload',
        'error_message',
    ];

    protected function casts(): array
    {
        return [
            'result_payload' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (AgentDelegation $delegation) {
            if (empty($delegation->uuid)) {
                $delegation->uuid = (string) Str::uuid();
            }
        });
    }

    public function fromAgent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'from_agent_id');
    }

    public function toAgent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'to_agent_id');
    }

    public function parentTask(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'parent_task_id');
    }

    public function delegatedTask(): BelongsTo
    {
        return $this->belongsTo(Task::class, 'delegated_task_id');
    }
}
