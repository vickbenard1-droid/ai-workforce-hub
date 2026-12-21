<?php

namespace App\Integrations\Services;

use App\Models\Integration;
use App\Models\IntegrationOAuthState;
use App\Models\Tenant;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Str;
use RuntimeException;

class OAuthConnectionService
{
    public function __construct(
        private readonly IntegrationRegistry $registry,
        private readonly AuditLogger $audit
    ) {}

    public function initiate(Tenant $tenant, User $user, string $providerKey, ?string $redirectUri = null): array
    {
        $adapter = $this->registry->resolve($providerKey);
        $state = Str::random(64);
        $codeVerifier = Str::random(64);
        $codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
        $callbackUrl = $redirectUri ?: rtrim(config('app.url'), '/') . "/api/v1/integrations/{$providerKey}/callback";

        IntegrationOAuthState::create([
            'state' => $state,
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'provider' => $providerKey,
            'code_verifier' => $codeVerifier,
            'redirect_uri' => $callbackUrl,
            'scopes' => $adapter->defaultScopes(),
            'expires_at' => now()->addMinutes(15),
        ]);

        try {
            $authUrl = $adapter->buildAuthorizationUrl($state, $callbackUrl, $codeChallenge);
            $status = 'ready';
        } catch (RuntimeException $e) {
            $authUrl = null;
            $status = 'awaiting_credentials';
        }

        return [
            'provider' => $providerKey,
            'state' => $state,
            'authorization_url' => $authUrl,
            'status' => $status,
            'scopes' => $adapter->defaultScopes(),
        ];
    }

    public function handleCallback(string $providerKey, string $state, string $code): Integration
    {
        $oauthState = IntegrationOAuthState::where('state', $state)
            ->where('provider', $providerKey)
            ->whereNull('consumed_at')
            ->first();

        if (! $oauthState || $oauthState->expires_at->isPast()) {
            throw new RuntimeException('Invalid or expired OAuth state parameter.');
        }

        $adapter = $this->registry->resolve($providerKey);
        $tokens = $adapter->exchangeCode($code, (string) $oauthState->redirect_uri, $oauthState->code_verifier);

        $oauthState->update(['consumed_at' => now()]);

        $catalog = $this->registry->catalog();
        $meta = $catalog[$providerKey];

        $integration = Integration::withoutGlobalScope('tenant')->updateOrCreate(
            ['tenant_id' => $oauthState->tenant_id, 'provider' => $providerKey],
            [
                'category' => $meta['category'],
                'auth_method' => 'oauth2',
                'name' => $meta['name'],
                'status' => 'connected',
                'encrypted_credentials' => $tokens,
                'scopes' => $oauthState->scopes ?? $adapter->defaultScopes(),
                'last_synced_at' => now(),
                'token_expires_at' => now()->addSeconds((int) ($tokens['expires_in'] ?? 3600)),
                'last_error' => null,
            ]
        );

        $this->audit->log('integration.oauth_connected', 'Integration', $integration->id, [
            'provider' => $providerKey,
        ], $oauthState->tenant_id, $oauthState->user_id);

        return $integration;
    }

    public function refresh(Integration $integration): Integration
    {
        $creds = $integration->encrypted_credentials ?? [];
        $refreshToken = $creds['refresh_token'] ?? null;

        if (! $refreshToken) {
            throw new RuntimeException("No refresh token available for [{$integration->provider}].");
        }

        $adapter = $this->registry->resolve($integration->provider);
        $newTokens = $adapter->refreshToken($refreshToken);

        $integration->update([
            'encrypted_credentials' => array_merge($creds, $newTokens),
            'token_expires_at' => now()->addSeconds((int) ($newTokens['expires_in'] ?? 3600)),
            'status' => 'connected',
            'last_error' => null,
        ]);

        return $integration->fresh();
    }

    public function disconnect(Integration $integration, ?int $userId = null): void
    {
        $integration->update([
            'status' => 'disconnected',
            'encrypted_credentials' => null,
            'token_expires_at' => null,
        ]);

        $this->audit->log('integration.disconnected', 'Integration', $integration->id, [
            'provider' => $integration->provider,
        ], $integration->tenant_id, $userId);
    }
}
