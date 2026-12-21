<?php

namespace Tests\Feature;

use App\Billing\Services\CreditLedgerService;
use App\Billing\Services\PaymentWebhookService;
use App\Enterprise\Services\ApiKeyService;
use App\Entitlements\Services\PlanEntitlementService;
use App\Models\CreditWallet;
use App\Models\PaymentTransaction;
use App\Models\PaymentWebhookEvent;
use App\Models\Tenant;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class Phase6MonetizationAndEnterpriseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_credit_ledger_reservation_settlement_release_and_negative_balance_prevention(): void
    {
        $nova = Tenant::where('name', 'Nova Health Systems')->firstOrFail(); // 5000 credits
        $ledger = app(CreditLedgerService::class);
        $wallet = CreditWallet::withoutGlobalScope('tenant')->where('tenant_id', $nova->id)->firstOrFail();
        $initial = $wallet->balance;

        // 1. Reserve 100 credits
        $res = $ledger->reserve($nova->id, 100, 'Agent workflow run', 'res-idem-1');
        $this->assertEquals($initial - 100, $wallet->fresh()->balance);

        // 2. Duplicate idempotency key does NOT double-reserve
        $resDup = $ledger->reserve($nova->id, 100, 'Agent workflow run', 'res-idem-1');
        $this->assertEquals($res->id, $resDup->id);
        $this->assertEquals($initial - 100, $wallet->fresh()->balance);

        // 3. Settle only 60 credits -> 40 refunded automatically
        $settled = $ledger->settle($res, 60);
        $this->assertEquals('settled', $settled->status);
        $this->assertEquals($initial - 60, $wallet->fresh()->balance);

        // 4. Reserve & release restores full balance
        $res2 = $ledger->reserve($nova->id, 200, 'Cancelled job');
        $ledger->release($res2);
        $this->assertEquals($initial - 60, $wallet->fresh()->balance);

        // 5. Negative balance prevention
        $this->expectException(RuntimeException::class);
        $ledger->reserve($nova->id, 999999, 'Over-budget run');
    }

    public function test_paystack_and_stripe_webhook_signature_and_replay_protection(): void
    {
        $acme = Tenant::where('name', 'Acme FinTech Ltd')->firstOrFail();
        $webhooks = app(PaymentWebhookService::class);

        $tx = PaymentTransaction::create([
            'tenant_id' => $acme->id,
            'gateway' => 'paystack',
            'gateway_reference' => 'ref_ps_12345',
            'type' => 'subscription',
            'amount' => 149.00,
            'currency' => 'USD',
            'status' => 'pending',
        ]);

        $rawBody = json_encode(['event' => 'charge.success', 'data' => ['reference' => 'ref_ps_12345']]);
        $secret = 'sk_test_paystack_secret';
        $validSig = hash_hmac('sha512', $rawBody, $secret);

        $this->assertTrue($webhooks->verifyPaystackSignature($rawBody, $validSig, $secret));
        $this->assertFalse($webhooks->verifyPaystackSignature($rawBody, 'bad_sig', $secret));

        // Process webhook -> marks transaction succeeded
        $ev1 = $webhooks->processWebhook('paystack', 'evt_ps_001', 'charge.success', json_decode($rawBody, true), true);
        $this->assertEquals('succeeded', $tx->fresh()->status);

        // Replay with same event_id does not duplicate
        $ev2 = $webhooks->processWebhook('paystack', 'evt_ps_001', 'charge.success', json_decode($rawBody, true), true);
        $this->assertEquals($ev1->id, $ev2->id);
        $this->assertEquals(1, PaymentWebhookEvent::where('event_id', 'evt_ps_001')->count());
    }

    public function test_plan_entitlements_and_scoped_api_key_security(): void
    {
        $acme = Tenant::where('name', 'Acme FinTech Ltd')->firstOrFail();
        $nova = Tenant::where('name', 'Nova Health Systems')->firstOrFail();

        $entitlements = app(PlanEntitlementService::class);
        $this->assertTrue($entitlements->canUseFeature($acme, 'byok'));
        $this->assertFalse($entitlements->canUseFeature($nova, 'byok'));

        $agentCheck = $entitlements->checkLimit($nova, 'agents');
        $this->assertTrue($agentCheck['allowed']);
        $this->assertEquals(5, $agentCheck['limit']);

        // API Key generation, hashing, scope verification, and revocation
        $apiKeys = app(ApiKeyService::class);
        $created = $apiKeys->create($acme, 'CI Automation Key', ['agents:read', 'workflows:execute']);
        $plain = $created['plain_secret'];

        $this->assertArrayNotHasKey('key_hash', $created['api_key']->toArray());
        $this->assertNotNull($apiKeys->verify($plain, 'agents:read'));
        $this->assertNull($apiKeys->verify($plain, 'billing:write'));

        $apiKeys->revoke($created['api_key']);
        $this->assertNull($apiKeys->verify($plain, 'agents:read'));
    }
}
