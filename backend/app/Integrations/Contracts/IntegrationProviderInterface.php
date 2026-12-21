<?php

namespace App\Integrations\Contracts;

use App\Models\Integration;

interface IntegrationProviderInterface
{
    public function providerKey(): string;

    public function category(): string;

    public function defaultScopes(): array;

    public function buildAuthorizationUrl(string $state, string $redirectUri, ?string $codeChallenge = null, array $scopes = []): string;

    public function exchangeCode(string $code, string $redirectUri, ?string $codeVerifier = null): array;

    public function refreshToken(string $refreshToken): array;

    public function testConnection(Integration $integration): array;
}
