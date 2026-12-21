<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class Integration extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'provider',
        'category',
        'auth_method',
        'name',
        'status',
        'encrypted_credentials',
        'settings',
        'scopes',
        'last_synced_at',
        'token_expires_at',
        'last_error',
    ];

    protected $hidden = ['encrypted_credentials'];

    protected function casts(): array
    {
        return [
            'encrypted_credentials' => 'encrypted:array',
            'settings' => 'array',
            'scopes' => 'array',
            'last_synced_at' => 'datetime',
            'token_expires_at' => 'datetime',
        ];
    }
}
