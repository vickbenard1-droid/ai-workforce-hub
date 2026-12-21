<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiProvider extends Model
{
    protected $fillable = [
        'name',
        'slug',
        'driver',
        'base_url',
        'status',
        'supports_streaming',
        'supports_tools',
        'is_platform_enabled',
        'priority',
        'config',
        'last_health_check_at',
        'avg_latency_ms',
        'last_error',
    ];

    protected function casts(): array
    {
        return [
            'supports_streaming' => 'boolean',
            'supports_tools' => 'boolean',
            'is_platform_enabled' => 'boolean',
            'config' => 'array',
            'last_health_check_at' => 'datetime',
        ];
    }

    public function models(): HasMany
    {
        return $this->hasMany(AiModel::class);
    }

    public function credentials(): HasMany
    {
        return $this->hasMany(ProviderCredential::class);
    }
}
