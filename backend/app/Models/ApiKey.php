<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ApiKey extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'uuid', 'tenant_id', 'created_by_user_id', 'name',
        'key_prefix', 'key_hash', 'scopes', 'rate_limit_per_minute',
        'expires_at', 'revoked_at', 'last_used_at',
    ];

    protected $hidden = ['key_hash'];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_used_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (ApiKey $key) {
            if (empty($key->uuid)) {
                $key->uuid = (string) Str::uuid();
            }
        });
    }
}
