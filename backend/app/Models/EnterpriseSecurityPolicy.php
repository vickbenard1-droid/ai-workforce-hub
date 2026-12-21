<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class EnterpriseSecurityPolicy extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'ip_allowlist', 'session_timeout_minutes',
        'enforce_mfa', 'sso_provider', 'verified_domain', 'audit_retention_days',
    ];

    protected function casts(): array
    {
        return [
            'ip_allowlist' => 'array',
            'enforce_mfa' => 'boolean',
        ];
    }
}
