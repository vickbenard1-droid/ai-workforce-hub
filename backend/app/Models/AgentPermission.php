<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentPermission extends Model
{
    protected $fillable = [
        'agent_id',
        'permission_key',
        'is_allowed',
        'requires_human_approval',
    ];

    protected function casts(): array
    {
        return [
            'is_allowed' => 'boolean',
            'requires_human_approval' => 'boolean',
        ];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }
}
