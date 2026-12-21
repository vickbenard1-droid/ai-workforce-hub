<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Agent extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'created_by_user_id',
        'ai_model_id',
        'name',
        'slug',
        'department',
        'description',
        'system_instructions',
        'personality',
        'operational_instructions',
        'knowledge_sources',
        'memory_config',
        'execution_limits',
        'is_platform_agent',
        'status',
        'current_version',
    ];

    protected function casts(): array
    {
        return [
            'knowledge_sources' => 'array',
            'memory_config' => 'array',
            'execution_limits' => 'array',
            'is_platform_agent' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Agent $agent) {
            if (empty($agent->uuid)) {
                $agent->uuid = (string) Str::uuid();
            }
            if (empty($agent->slug)) {
                $agent->slug = Str::slug($agent->name) . '-' . Str::lower(Str::random(4));
            }
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function aiModel(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'ai_model_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(AgentVersion::class)->orderByDesc('version_number');
    }

    public function tools(): HasMany
    {
        return $this->hasMany(AgentTool::class);
    }

    public function permissions(): HasMany
    {
        return $this->hasMany(AgentPermission::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(AgentSession::class);
    }
}
