<?php

namespace App\Http\Middleware;

use App\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantPermission
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $membership = $this->tenantContext->membership();

        if (! $membership || ! $membership->hasPermission($permission)) {
            return response()->json([
                'message' => "Forbidden: Missing required workspace permission [{$permission}].",
            ], 403);
        }

        return $next($request);
    }
}
