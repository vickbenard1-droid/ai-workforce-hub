<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ExecutionRecord extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'uuid',
        'idempotency_key',
        'tenant_id',
        'task_id',
        'agent_id',
        'user_id',
        'ai_provider_id',
        'ai_model_id',
        'status',
        'prompt_tokens',
        'completion_tokens',
        'total_tokens',
        'credits_used',
        'estimated_cost',
        'latency_ms',
        'used_fallback',
        'error_message',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'estimated_cost' => 'decimal:6',
            'used_fallback' => 'boolean',
            'metadata' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ExecutionRecord $record) {
            if (empty($record->uuid)) {
                $record->uuid = (string) Str::uuid();
            }
        });
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(AiProvider::class, 'ai_provider_id');
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'ai_model_id');
    }
}
