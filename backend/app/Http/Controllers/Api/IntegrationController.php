<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Integrations\Services\IntegrationHealthService;
use App\Integrations\Services\IntegrationRegistry;
use App\Integrations\Services\OAuthConnectionService;
use App\Models\Integration;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IntegrationController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly IntegrationRegistry $registry,
        private readonly OAuthConnectionService $oauth,
        private readonly IntegrationHealthService $health
    ) {}

    public function available(): JsonResponse
    {
        return response()->json(['providers' => $this->registry->availableForUi()]);
    }

    public function connect(Request $request, string $provider): JsonResponse
    {
        $validated = $request->validate([
            'redirect_uri' => ['nullable', 'url'],
        ]);

        $result = $this->oauth->initiate(
            $this->tenantContext->get(),
            $request->user(),
            $provider,
            $validated['redirect_uri'] ?? null
        );

        return response()->json($result, 201);
    }

    public function callback(Request $request, string $provider): JsonResponse
    {
        $validated = $request->validate([
            'state' => ['required', 'string'],
            'code' => ['required', 'string'],
        ]);

        $integration = $this->oauth->handleCallback($provider, $validated['state'], $validated['code']);

        return response()->json(['integration' => $integration]);
    }

    public function show(int $connectionId): JsonResponse
    {
        $integration = Integration::findOrFail($connectionId);
        return response()->json(['integration' => $integration]);
    }

    public function destroy(Request $request, int $connectionId): JsonResponse
    {
        $integration = Integration::findOrFail($connectionId);
        $this->oauth->disconnect($integration, $request->user()->id);

        return response()->json(['message' => 'Integration disconnected and credentials revoked.']);
    }

    public function test(int $connectionId): JsonResponse
    {
        $integration = Integration::findOrFail($connectionId);
        return response()->json(['health' => $this->health->check($integration)]);
    }
}
