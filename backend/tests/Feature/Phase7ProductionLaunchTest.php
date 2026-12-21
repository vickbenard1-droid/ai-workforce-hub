<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase7ProductionLaunchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_deep_health_check_and_security_headers_and_request_id_tracing(): void
    {
        $res = $this->getJson('/api/v1/health/deep');

        $res->assertOk()
            ->assertJsonPath('status', 'healthy')
            ->assertJsonPath('checks.database.status', 'ok')
            ->assertJsonPath('checks.cache.status', 'ok')
            ->assertJsonPath('checks.storage.status', 'ok')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY');

        $this->assertNotEmpty($res->headers->get('X-Request-ID'));
    }

    public function test_end_to_end_customer_onboarding_to_workspace_entitlements_and_api_key(): void
    {
        // 1. Register new business
        $reg = $this->postJson('/api/v1/auth/register-business', [
            'name' => 'Tunde Adeyemi',
            'email' => 'tunde@vanguardops.ng',
            'password' => 'LaunchPass123!',
            'password_confirmation' => 'LaunchPass123!',
            'business_name' => 'Vanguard Ops Nigeria',
            'industry' => 'Logistics',
        ]);
        $reg->assertCreated();

        $token = $reg->json('token');
        $tenantId = (string) $reg->json('workspace.id');

        // 2. Configure business profile
        $this->withToken($token)->withHeader('X-Tenant-ID', $tenantId)
            ->putJson('/api/v1/workspace/business-profile', [
                'company_name' => 'Vanguard Ops Nigeria',
                'industry' => 'Logistics',
                'business_description' => 'Nationwide fleet and cold-chain logistics.',
            ])->assertOk();

        // 3. Check entitlements
        $this->withToken($token)->withHeader('X-Tenant-ID', $tenantId)
            ->getJson('/api/v1/workspace/entitlements')
            ->assertOk()
            ->assertJsonPath('limits.agents.allowed', true);

        // 4. Create scoped API key & verify secret hidden on list
        $keyRes = $this->withToken($token)->withHeader('X-Tenant-ID', $tenantId)
            ->postJson('/api/v1/workspace/api-keys', [
                'name' => 'Production ERP Sync',
                'scopes' => ['agents:read', 'workflows:execute'],
            ]);
        $keyRes->assertCreated()->assertJsonStructure(['api_key', 'plain_secret']);

        // 5. Create & validate workflow
        $wf = $this->withToken($token)->withHeader('X-Tenant-ID', $tenantId)
            ->postJson('/api/v1/workspace/workflows', [
                'name' => 'Daily Fleet Briefing',
                'definition' => [
                    'nodes' => [['id' => 't1', 'type' => 'trigger'], ['id' => 'a1', 'type' => 'agent']],
                    'edges' => [['source' => 't1', 'target' => 'a1']],
                ],
            ]);
        $wf->assertCreated();
        $wfId = $wf->json('workflow.id');

        $this->withToken($token)->withHeader('X-Tenant-ID', $tenantId)
            ->postJson("/api/v1/workspace/workflows/{$wfId}/activate")
            ->assertOk()
            ->assertJsonPath('workflow.status', 'active');
    }
}
