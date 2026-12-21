<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IntegrationOAuthState extends Model
{
    protected $table = 'integration_oauth_states';

    protected $fillable = [
        'state',
        'tenant_id',
        'user_id',
        'provider',
        'code_verifier',
        'redirect_uri',
        'scopes',
        'expires_at',
        'consumed_at',
    ];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'expires_at' => 'datetime',
            'consumed_at' => 'datetime',
        ];
    }
}
