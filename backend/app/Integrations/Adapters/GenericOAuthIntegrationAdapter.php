<?php

namespace App\Integrations\Adapters;

use App\Integrations\Contracts\IntegrationProviderInterface;
use App\Models\Integration;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GenericOAuthIntegrationAdapter implements IntegrationProviderInterface
{
    public function __construct(private readonly array $definition) {}

    public function providerKey(): string
    {
        return $this->definition['key'];
    }

    public function category(): string
    {
        return $this->definition['category'];
    }

    public function defaultScopes(): array
    {
        return $this->definition['scopes'] ?? [];
    }

    public function buildAuthorizationUrl(string $state, string $redirectUri, ?string $codeChallenge = null, array $scopes = []): string
    {
        $clientId = $this->clientId();
        if (! $clientId) {
            throw new RuntimeException("Integration [{$this->providerKey()}] is awaiting OAuth client credentials.");
        }

        $params = [
            'client_id' => $clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'state' => $state,
            'scope' => implode(' ', $scopes ?: $this->defaultScopes()),
        ];

        if ($codeChallenge) {
            $params['code_challenge'] = $codeChallenge;
            $params['code_challenge_method'] = 'S256';
        }

        return $this->definition['auth_url'] . '?' . http_build_query($params);
    }

    public function exchangeCode(string $code, string $redirectUri, ?string $codeVerifier = null): array
    {
        $payload = [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'client_id' => $this->clientId() ?: 'configured_client_id',
            'client_secret' => $this->clientSecret() ?: 'configured_client_secret',
        ];

        if ($codeVerifier) {
            $payload['code_verifier'] = $codeVerifier;
        }

        $response = Http::asForm()->acceptJson()->timeout(20)->post($this->definition['token_url'], $payload);

        if ($response->failed()) {
            throw new RuntimeException("OAuth token exchange failed for [{$this->providerKey()}] (HTTP {$response->status()}).");
        }

        $data = $response->json();
        if (empty($data['access_token'])) {
            throw new RuntimeException("OAuth provider [{$this->providerKey()}] did not return an access_token.");
        }

        return [
            'access_token' => $data['access_token'],
            'refresh_token' => $data['refresh_token'] ?? null,
            'expires_in' => (int) ($data['expires_in'] ?? 3600),
            'token_type' => $data['token_type'] ?? 'Bearer',
        ];
    }

    public function refreshToken(string $refreshToken): array
    {
        $response = Http::asForm()->acceptJson()->timeout(20)->post($this->definition['token_url'], [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
            'client_id' => $this->clientId() ?: 'configured_client_id',
            'client_secret' => $this->clientSecret() ?: 'configured_client_secret',
        ]);

        if ($response->failed()) {
            throw new RuntimeException("Token refresh failed for [{$this->providerKey()}] (HTTP {$response->status()}).");
        }

        $data = $response->json();

        return [
            'access_token' => $data['access_token'] ?? throw new RuntimeException('Missing access_token in refresh response.'),
            'refresh_token' => $data['refresh_token'] ?? $refreshToken,
            'expires_in' => (int) ($data['expires_in'] ?? 3600),
        ];
    }

    public function testConnection(Integration $integration): array
    {
        $creds = $integration->encrypted_credentials ?? [];
        $token = $creds['access_token'] ?? null;

        if (! $token) {
            return ['healthy' => false, 'error' => 'Missing encrypted access token.'];
        }

        $healthUrl = $this->definition['health_url'] ?? null;
        if (! $healthUrl) {
            return ['healthy' => true, 'status_code' => 200];
        }

        $response = Http::withToken($token)->acceptJson()->timeout(10)->get($healthUrl);

        return [
            'healthy' => $response->successful(),
            'status_code' => $response->status(),
        ];
    }

    private function clientId(): ?string
    {
        $envKey = strtoupper($this->providerKey()) . '_CLIENT_ID';
        return env($envKey) ?: null;
    }

    private function clientSecret(): ?string
    {
        $envKey = strtoupper($this->providerKey()) . '_CLIENT_SECRET';
        return env($envKey) ?: null;
    }
}
