<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class SocialAccount extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'uuid',
        'tenant_id',
        'platform',
        'account_name',
        'account_handle',
        'external_account_id',
        'encrypted_access_token',
        'encrypted_refresh_token',
        'token_expires_at',
        'permissions',
        'status',
    ];

    protected $hidden = [
        'encrypted_access_token',
        'encrypted_refresh_token',
    ];

    protected function casts(): array
    {
        return [
            'encrypted_access_token' => 'encrypted',
            'encrypted_refresh_token' => 'encrypted',
            'token_expires_at' => 'datetime',
            'permissions' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (SocialAccount $account) {
            if (empty($account->uuid)) {
                $account->uuid = (string) Str::uuid();
            }
        });
    }
}
