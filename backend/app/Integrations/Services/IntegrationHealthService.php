<?php

namespace App\Integrations\Services;

use App\Models\Integration;

class IntegrationHealthService
{
    public function __construct(private readonly IntegrationRegistry $registry) {}

    public function check(Integration $integration): array
    {
        $adapter = $this->registry->resolve($integration->provider);
        $result = $adapter->testConnection($integration);

        $healthy = (bool) ($result['healthy'] ?? false);

        $integration->update([
            'status' => $healthy ? 'connected' : 'error',
            'last_synced_at' => $healthy ? now() : $integration->last_synced_at,
            'last_error' => $healthy ? null : ($result['error'] ?? ('HTTP ' . ($result['status_code'] ?? 'error'))),
        ]);

        return [
            'integration_id' => $integration->id,
            'provider' => $integration->provider,
            'healthy' => $healthy,
            'status' => $integration->status,
            'token_expires_at' => $integration->token_expires_at?->toIso8601String(),
        ];
    }
}
