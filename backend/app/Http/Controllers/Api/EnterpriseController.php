<?php

namespace App\Http\Controllers\Api;

use App\Billing\Services\CreditLedgerService;
use App\Billing\Services\PaymentWebhookService;
use App\Enterprise\Services\ApiKeyService;
use App\Entitlements\Services\PlanEntitlementService;
use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\EnterpriseSecurityPolicy;
use App\Models\PaymentTransaction;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EnterpriseController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly PlanEntitlementService $entitlements,
        private readonly CreditLedgerService $ledger,
        private readonly ApiKeyService $apiKeys,
        private readonly PaymentWebhookService $webhooks
    ) {}

    public function entitlements(): JsonResponse
    {
        $tenant = $this->tenantContext->get();
        return response()->json([
            'limits' => [
                'agents' => $this->entitlements->checkLimit($tenant, 'agents'),
                'team_members' => $this->entitlements->checkLimit($tenant, 'team_members'),
                'workflows' => $this->entitlements->checkLimit($tenant, 'workflows'),
                'integrations' => $this->entitlements->checkLimit($tenant, 'integrations'),
                'departments' => $this->entitlements->checkLimit($tenant, 'departments'),
            ],
        ]);
    }

    public function listApiKeys(): JsonResponse
    {
        return response()->json(['api_keys' => ApiKey::latest()->get()]);
    }

    public function createApiKey(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'scopes' => ['nullable', 'array'],
            'expires_in_days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);

        $result = $this->apiKeys->create(
            $this->tenantContext->get(),
            $validated['name'],
            $validated['scopes'] ?? ['agents:read'],
            $request->user()->id,
            $validated['expires_in_days'] ?? null
        );

        return response()->json($result, 201);
    }

    public function revokeApiKey(Request $request, int $id): JsonResponse
    {
        $key = ApiKey::findOrFail($id);
        $this->apiKeys->revoke($key, $request->user()->id);
        return response()->json(['message' => 'API key revoked.']);
    }

    public function getSecurityPolicy(): JsonResponse
    {
        return response()->json(['security_policy' => EnterpriseSecurityPolicy::first()]);
    }

    public function upsertSecurityPolicy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ip_allowlist' => ['nullable', 'array'],
            'session_timeout_minutes' => ['nullable', 'integer', 'min:15', 'max:1440'],
            'enforce_mfa' => ['nullable', 'boolean'],
            'sso_provider' => ['nullable', 'in:saml2,oidc'],
            'verified_domain' => ['nullable', 'string', 'max:150'],
            'audit_retention_days' => ['nullable', 'integer', 'min:30', 'max:3650'],
        ]);

        $policy = EnterpriseSecurityPolicy::updateOrCreate(
            ['tenant_id' => $this->tenantContext->id()],
            $validated
        );

        return response()->json(['security_policy' => $policy]);
    }

    public function transactions(): JsonResponse
    {
        return response()->json(['transactions' => PaymentTransaction::latest()->limit(50)->get()]);
    }

    public function handleWebhook(Request $request, string $gateway): JsonResponse
    {
        $rawBody = $request->getContent();
        $payload = $request->all();
        $eventId = (string) ($payload['id'] ?? $payload['data']['reference'] ?? '');

        if ($gateway === 'paystack') {
            $sig = (string) $request->header('x-paystack-signature', '');
            $secret = (string) config('services.paystack.secret_key', '');
            $valid = $secret !== '' && $this->webhooks->verifyPaystackSignature($rawBody, $sig, $secret);
        } elseif ($gateway === 'stripe') {
            $sig = (string) $request->header('stripe-signature', '');
            $secret = (string) config('services.stripe.webhook_secret', '');
            $valid = $secret !== '' && $this->webhooks->verifyStripeSignature($rawBody, $sig, $secret);
        } else {
            return response()->json(['message' => 'Unsupported payment gateway.'], 400);
        }

        if (! $valid) {
            return response()->json(['message' => 'Invalid webhook signature.'], 401);
        }

        $event = $this->webhooks->processWebhook($gateway, $eventId, (string) ($payload['event'] ?? $payload['type'] ?? 'unknown'), $payload, true);
        return response()->json(['event_id' => $event->event_id, 'status' => $event->status]);
    }
}
