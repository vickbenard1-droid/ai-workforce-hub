<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class AgentMemory extends Model
{
    use BelongsToTenant, SoftDeletes;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'agent_id',
        'created_by_user_id',
        'memory_type',
        'scope',
        'title',
        'content',
        'embedding_vector',
        'tags',
        'relevance_score',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'embedding_vector' => 'array',
            'tags' => 'array',
            'relevance_score' => 'float',
            'expires_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (AgentMemory $memory) {
            if (empty($memory->uuid)) {
                $memory->uuid = (string) Str::uuid();
            }
        });
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }
}
