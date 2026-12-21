<?php

namespace App\Services\AiGateway;

use App\Models\AiProvider;
use Throwable;

class ProviderHealthService
{
    public function __construct(private readonly AiModelGateway $gateway) {}

    public function checkProvider(AiProvider $provider, ?int $tenantId = null): array
    {
        $credential = $this->gateway->resolveCredential($provider, $tenantId);

        if (! $credential) {
            $provider->update([
                'last_health_check_at' => now(),
                'last_error' => 'No active credential configured.',
            ]);

            return [
                'provider' => $provider->slug,
                'healthy' => false,
                'status' => $provider->status,
                'error' => 'No active credential configured.',
            ];
        }

        try {
            $adapter = $this->gateway->resolveAdapter($provider->driver, $provider->slug, $provider->base_url);
            $result = $adapter->healthCheck($credential->encrypted_api_key, $provider->base_url);

            $healthy = (bool) ($result['healthy'] ?? false);
            $latency = (int) ($result['latency_ms'] ?? 0);

            $provider->update([
                'status' => $healthy ? 'active' : 'degraded',
                'last_health_check_at' => now(),
                'avg_latency_ms' => $latency,
                'last_error' => $healthy ? null : 'HTTP ' . ($result['status_code'] ?? 'error'),
            ]);

            if ($healthy) {
                $credential->update(['last_verified_at' => now()]);
            }

            return [
                'provider' => $provider->slug,
                'healthy' => $healthy,
                'status' => $provider->status,
                'latency_ms' => $latency,
                'status_code' => $result['status_code'] ?? null,
            ];
        } catch (Throwable $e) {
            $provider->update([
                'status' => 'offline',
                'last_health_check_at' => now(),
                'last_error' => substr($e->getMessage(), 0, 500),
            ]);

            return [
                'provider' => $provider->slug,
                'healthy' => false,
                'status' => 'offline',
                'error' => 'Health check failed.',
            ];
        }
    }
}
