<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class AgentTeam extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'manager_agent_id',
        'name',
        'department',
        'description',
        'team_instructions',
        'knowledge_sources',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'knowledge_sources' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (AgentTeam $team) {
            if (empty($team->uuid)) {
                $team->uuid = (string) Str::uuid();
            }
        });
    }

    public function manager(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'manager_agent_id');
    }

    public function members(): BelongsToMany
    {
        return $this->belongsToMany(Agent::class, 'agent_team_members')
            ->withPivot('role')
            ->withTimestamps();
    }
}
