<?php

namespace Tests\Feature;

use App\Integrations\Services\IntegrationHealthService;
use App\Integrations\Services\IntegrationRegistry;
use App\Integrations\Services\OAuthConnectionService;
use App\Models\Integration;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Workflow;
use App\Models\WorkflowTemplate;
use App\Services\Autonomous\AutonomousExecutionService;
use App\Services\Workflow\ConditionEvaluator;
use App\Services\Workflow\WorkflowEngineService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class Phase4IntegrationsAndWorkflowsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_integration_registry_oauth_state_pkce_encryption_refresh_and_isolation(): void
    {
        $acme = Tenant::where('name', 'Acme FinTech Ltd')->firstOrFail();
        $nova = Tenant::where('name', 'Nova Health Systems')->firstOrFail();
        $acmeOwner = User::where('email', 'adaeze@acmefintech.com')->firstOrFail();
        $novaOwner = User::where('email', 'liam@novahealth.io')->firstOrFail();

        $registry = app(IntegrationRegistry::class);
        $this->assertGreaterThanOrEqual(16, count($registry->catalog()));

        $oauth = app(OAuthConnectionService::class);
        $init = $oauth->initiate($acme, $acmeOwner, 'github');
        $this->assertNotEmpty($init['state']);

        // Mock GitHub token exchange + refresh + health check
        Http::fake([
            'https://github.com/login/oauth/access_token' => Http::sequence()
                ->push(['access_token' => 'gho_secret_token_111', 'refresh_token' => 'ghr_refresh_111', 'expires_in' => 3600], 200)
                ->push(['access_token' => 'gho_rotated_token_222', 'refresh_token' => 'ghr_refresh_222', 'expires_in' => 3600], 200),
            'https://api.github.com/user' => Http::response(['login' => 'acme-bot'], 200),
        ]);

        // 1. Callback exchanges code and encrypts credentials
        $integration = $oauth->handleCallback('github', $init['state'], 'auth_code_xyz');
        $this->assertEquals('connected', $integration->status);
        $this->assertArrayNotHasKey('encrypted_credentials', $integration->toArray());

        $rawRow = DB::table('integrations')->where('id', $integration->id)->first();
        $this->assertStringNotContainsString('gho_secret_token_111', (string) $rawRow->encrypted_credentials);

        // 2. Replay of consumed state MUST fail
        try {
            $oauth->handleCallback('github', $init['state'], 'auth_code_xyz');
            $this->fail('Replayed OAuth state should be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Invalid or expired OAuth state', $e->getMessage());
        }

        // 3. Token refresh rotates encrypted credentials
        $refreshed = $oauth->refresh($integration);
        $this->assertEquals('gho_rotated_token_222', $refreshed->encrypted_credentials['access_token']);

        // 4. Health check succeeds
        $health = app(IntegrationHealthService::class)->check($refreshed);
        $this->assertTrue($health['healthy']);

        // 5. Cross-tenant isolation: Nova cannot view Acme's integration
        $novaToken = $novaOwner->createToken('test')->plainTextToken;
        $this->withToken($novaToken)
            ->withHeader('X-Tenant-ID', (string) $nova->id)
            ->getJson("/api/v1/workspace/integrations/{$integration->id}")
            ->assertNotFound();
    }

    public function test_workflow_validation_cycle_protection_conditions_approval_and_idempotency(): void
    {
        $acme = Tenant::where('name', 'Acme FinTech Ltd')->firstOrFail();
        $engine = app(WorkflowEngineService::class);

        // 1. Cycle detection blocks invalid cyclic workflow
        $cyclic = Workflow::create([
            'tenant_id' => $acme->id,
            'name' => 'Cyclic Test',
            'definition' => [
                'nodes' => [['id' => 'a', 'type' => 'action'], ['id' => 'b', 'type' => 'action']],
                'edges' => [['source' => 'a', 'target' => 'b'], ['source' => 'b', 'target' => 'a']],
            ],
        ]);
        $val = $engine->validate($cyclic);
        $this->assertFalse($val['valid']);

        // 2. Safe condition evaluator (AND/OR)
        $eval = app(ConditionEvaluator::class);
        $this->assertTrue($eval->evaluateGroup([
            'logic' => 'AND',
            'rules' => [
                ['field' => 'score', 'operator' => 'gte', 'value' => 80],
                ['field' => 'region', 'operator' => 'equals', 'value' => 'EMEA'],
            ],
        ], ['score' => 92, 'region' => 'EMEA']));

        // 3. Approval checkpoint + idempotent execution
        $wf = Workflow::create([
            'tenant_id' => $acme->id,
            'name' => 'Lead Approval Pipeline',
            'definition' => [
                'nodes' => [
                    ['id' => 'n1', 'type' => 'condition', 'config' => ['logic' => 'AND', 'rules' => [['field' => 'score', 'operator' => 'gte', 'value' => 50]]]],
                    ['id' => 'n2', 'type' => 'approval', 'config' => ['summary' => 'Approve outbound email']],
                ],
                'edges' => [['source' => 'n1', 'target' => 'n2']],
            ],
        ]);

        $exec1 = $engine->execute($acme, $wf, ['score' => 75], 'webhook', null, 'wf-idem-100');
        $this->assertEquals('awaiting_approval', $exec1->status);

        // Duplicate idempotency key returns same execution
        $execDup = $engine->execute($acme, $wf, ['score' => 75], 'webhook', null, 'wf-idem-100');
        $this->assertEquals($exec1->id, $execDup->id);

        // Cancellation
        $cancelled = $engine->cancel($exec1);
        $this->assertEquals('cancelled', $cancelled->status);

        // 4. Webhook HMAC signature verification
        $sig = hash_hmac('sha256', '{"event":"lead.created"}', 'whsec_test_123');
        $this->assertTrue($engine->verifyWebhookSignature('{"event":"lead.created"}', $sig, 'whsec_test_123'));
        $this->assertFalse($engine->verifyWebhookSignature('{"event":"lead.created"}', 'invalid_sig', 'whsec_test_123'));
    }

    public function test_autonomous_execution_modes_budget_controls_and_seven_templates(): void
    {
        $acme = Tenant::where('name', 'Acme FinTech Ltd')->firstOrFail();
        $service = app(AutonomousExecutionService::class);

        // Supervised mode starts in awaiting_approval
        $supervised = $service->createAndStartPlan($acme, 'Prepare weekly business performance report', 'supervised', ['max_credits' => 250]);
        $this->assertEquals('awaiting_approval', $supervised->status);
        $this->assertCount(4, $supervised->subtasks);
        $this->assertEquals(250, $supervised->budget_limits['max_credits']);

        // Semi-autonomous mode starts running, supports pause -> resume -> cancel
        $semi = $service->createAndStartPlan($acme, 'Audit Q4 KPIs', 'semi_autonomous');
        $this->assertEquals('running', $semi->status);
        $this->assertEquals('paused', $service->pause($semi)->status);
        $this->assertEquals('running', $service->resume($semi->fresh())->status);
        $this->assertEquals('cancelled', $service->cancel($semi->fresh())->status);

        // All 7 prebuilt business automation templates are seeded
        $this->assertEquals(7, WorkflowTemplate::where('is_active', true)->count());
    }
}
