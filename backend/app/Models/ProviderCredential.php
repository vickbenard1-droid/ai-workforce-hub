<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProviderCredential extends Model
{
    protected $fillable = [
        'tenant_id',
        'ai_provider_id',
        'mode',
        'label',
        'encrypted_api_key',
        'encrypted_extra_config',
        'key_hint',
        'is_active',
        'last_used_at',
        'last_verified_at',
    ];

    protected $hidden = [
        'encrypted_api_key',
        'encrypted_extra_config',
    ];

    protected function casts(): array
    {
        return [
            'encrypted_api_key' => 'encrypted',
            'encrypted_extra_config' => 'encrypted:array',
            'is_active' => 'boolean',
            'last_used_at' => 'datetime',
            'last_verified_at' => 'datetime',
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(AiProvider::class, 'ai_provider_id');
    }
}
