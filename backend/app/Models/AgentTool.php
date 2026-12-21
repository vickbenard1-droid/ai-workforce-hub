<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentTool extends Model
{
    protected $fillable = [
        'agent_id',
        'tool_key',
        'name',
        'description',
        'config',
        'requires_approval',
        'is_enabled',
    ];

    protected function casts(): array
    {
        return [
            'config' => 'array',
            'requires_approval' => 'boolean',
            'is_enabled' => 'boolean',
        ];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }
}
