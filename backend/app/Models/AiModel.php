<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiModel extends Model
{
    protected $fillable = [
        'ai_provider_id',
        'model_key',
        'display_name',
        'context_window',
        'max_output_tokens',
        'input_cost_per_1k',
        'output_cost_per_1k',
        'credits_per_1k_tokens',
        'capabilities',
        'is_active',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'input_cost_per_1k' => 'decimal:6',
            'output_cost_per_1k' => 'decimal:6',
            'capabilities' => 'array',
            'is_active' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(AiProvider::class, 'ai_provider_id');
    }

    public function supportsCapability(string $capability): bool
    {
        return in_array($capability, $this->capabilities ?? [], true);
    }
}
