<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Models\TenantMembership;
use App\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantAccess
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $tenantIdentifier = $request->header('X-Tenant-ID') ?? $request->route('tenant');

        $tenant = null;
        if ($tenantIdentifier) {
            $tenant = is_numeric($tenantIdentifier)
                ? Tenant::find($tenantIdentifier)
                : Tenant::where('uuid', $tenantIdentifier)->orWhere('slug', $tenantIdentifier)->first();
        } else {
            // Fall back to user's first active workspace if not explicitly provided
            $firstMembership = TenantMembership::with('tenant')
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->first();
            $tenant = $firstMembership?->tenant;
        }

        if (! $tenant) {
            return response()->json(['message' => 'Workspace not found or not specified.'], 404);
        }

        if ($tenant->status === 'suspended') {
            return response()->json(['message' => 'Workspace is suspended.'], 403);
        }

        $membership = TenantMembership::with('role.permissions')
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->first();

        if (! $membership) {
            return response()->json(['message' => 'Forbidden: You do not have access to this workspace.'], 403);
        }

        $this->tenantContext->set($tenant, $membership);

        try {
            return $next($request);
        } finally {
            $this->tenantContext->clear();
        }
    }
}
