<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Http\Request;

class AuditLogger
{
    public function log(
        string $action,
        ?string $resourceType = null,
        string|int|null $resourceId = null,
        array $metadata = [],
        ?int $tenantId = null,
        ?int $userId = null,
        ?Request $request = null
    ): AuditLog {
        $req = $request ?? request();
        $resolvedTenantId = $tenantId ?? app(TenantContext::class)->id();
        $resolvedUserId = $userId ?? auth()->id();

        return AuditLog::create([
            'tenant_id' => $resolvedTenantId,
            'user_id' => $resolvedUserId,
            'action' => $action,
            'resource_type' => $resourceType,
            'resource_id' => $resourceId !== null ? (string) $resourceId : null,
            'ip_address' => $req?->ip(),
            'user_agent' => $req ? substr((string) $req->userAgent(), 0, 250) : null,
            'metadata' => $metadata,
        ]);
    }
}
