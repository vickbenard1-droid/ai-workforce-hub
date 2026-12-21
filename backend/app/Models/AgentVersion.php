<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentVersion extends Model
{
    protected $fillable = [
        'agent_id',
        'version_number',
        'ai_model_id',
        'system_instructions',
        'personality',
        'operational_instructions',
        'config_snapshot',
        'change_summary',
        'created_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'config_snapshot' => 'array',
        ];
    }

    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }
}
