<?php

namespace App\Enterprise\Services;

use App\Models\ApiKey;
use App\Models\Tenant;
use App\Services\AuditLogger;
use Illuminate\Support\Str;

class ApiKeyService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Create a scoped API key. Plaintext secret is returned ONLY once at creation.
     */
    public function create(Tenant $tenant, string $name, array $scopes = ['agents:read'], ?int $userId = null, ?int $expiresInDays = null): array
    {
        $plainSecret = 'awh_live_' . Str::random(40);
        $prefix = substr($plainSecret, 0, 14);
        $hash = hash('sha256', $plainSecret);

        $apiKey = ApiKey::create([
            'tenant_id' => $tenant->id,
            'created_by_user_id' => $userId,
            'name' => $name,
            'key_prefix' => $prefix,
            'key_hash' => $hash,
            'scopes' => $scopes,
            'expires_at' => $expiresInDays ? now()->addDays($expiresInDays) : null,
        ]);

        $this->audit->log('enterprise.api_key_created', 'ApiKey', $apiKey->id, ['name' => $name, 'scopes' => $scopes], $tenant->id, $userId);

        return [
            'api_key' => $apiKey,
            'plain_secret' => $plainSecret,
        ];
    }

    public function verify(string $plainSecret, ?string $requiredScope = null): ?ApiKey
    {
        $hash = hash('sha256', $plainSecret);
        $key = ApiKey::withoutGlobalScope('tenant')
            ->where('key_hash', $hash)
            ->whereNull('revoked_at')
            ->first();

        if (! $key) {
            return null;
        }
        if ($key->expires_at && $key->expires_at->isPast()) {
            return null;
        }
        if ($requiredScope && ! in_array($requiredScope, $key->scopes ?? [], true)) {
            return null;
        }

        $key->update(['last_used_at' => now()]);
        return $key;
    }

    public function revoke(ApiKey $apiKey, ?int $userId = null): void
    {
        $apiKey->update(['revoked_at' => now()]);
        $this->audit->log('enterprise.api_key_revoked', 'ApiKey', $apiKey->id, [], $apiKey->tenant_id, $userId);
    }
}
