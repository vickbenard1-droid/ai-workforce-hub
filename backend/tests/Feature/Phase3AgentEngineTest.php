<?php

namespace Tests\Feature;

use App\Models\Agent;
use App\Models\AiProvider;
use App\Models\ExecutionEvent;
use App\Models\ProviderCredential;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\Task;
use App\Models\Tenant;
use App\Models\ToolDefinition;
use App\Models\User;
use App\Services\AgentEngine\AgentMemoryService;
use App\Services\AgentEngine\AgentOrchestrator;
use App\Services\AgentEngine\AgentRuntimeService;
use App\Services\AgentEngine\TaskDelegationService;
use App\Services\AgentEngine\ToolExecutionService;
use App\Services\Social\SocialPublishingService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class Phase3AgentEngineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_seven_core_ai_employees_and_tool_registry_are_seeded(): void
    {
        $expectedEmployees = [
            'Executive Assistant',
            'Software Developer',
            'IT Support',
            'Marketing Specialist',
            'Finance Analyst',
            'Research Analyst',
            'Social Media Manager',
        ];

        foreach ($expectedEmployees as $name) {
            $agent = Agent::where('name', $name)->where('is_platform_agent', true)->first();
            $this->assertNotNull($agent, "Core employee [{$name}] must be seeded.");
            $this->assertGreaterThan(0, $agent->tools()->count(), "Core employee [{$name}] must have assigned tools.");
        }

        $this->assertGreaterThanOrEqual(15, ToolDefinition::count());
    }

    public function test_agent_memory_system_creation_semantic_retrieval_and_tenant_isolation(): void
    {
        $acme = Tenant::where('name', 'Acme FinTech Ltd')->firstOrFail();
        $nova = Tenant::where('name', 'Nova Health Systems')->firstOrFail();
        $service = app(AgentMemoryService::class);

        $service->store($acme->id, 'semantic', 'Acme offers instant cross-border merchant settlements in 12 currencies.', null, 'workspace', 'Core Product');
        $service->store($acme->id, 'procedural', 'Always escalate wire transfers above $50,000 to compliance.', null, 'workspace', 'Wire SOP');
        $service->store($nova->id, 'semantic', 'Nova operates 14 outpatient clinics with HIPAA-compliant scheduling.', null, 'workspace', 'Clinic Profile');

        $acmeResults = $service->retrieve($acme->id, null, 'cross-border merchant settlements');
        $this->assertCount(2, $acmeResults);
        $this->assertStringContainsString('cross-border', $acmeResults->first()->content);

        // Tenant isolation: Nova must NEVER retrieve Acme memories
        $novaResults = $service->retrieve($nova->id, null, 'cross-border merchant settlements');
        $this->assertCount(1, $novaResults);
        $this->assertStringContainsString('Nova', $novaResults->first()->content);
    }

    public function test_tool_execution_enforces_permissions_approvals_and_idempotency(): void
    {
        $acme = Tenant::where('name', 'Acme FinTech Ltd')->firstOrFail();
        $execAssistant = Agent::where('name', 'Executive Assistant')->where('is_platform_agent', true)->firstOrFail();
        $executor = app(ToolExecutionService::class);

        // 1. Permitted non-sensitive tool succeeds
        $res1 = $executor->execute($acme, $execAssistant, 'documents.create_report', ['title' => 'Board Brief'], null, null, false, 'tool-idem-1');
        $this->assertEquals('succeeded', $res1['status']);

        // 2. Duplicate idempotency key prevented
        $resDup = $executor->execute($acme, $execAssistant, 'documents.create_report', ['title' => 'Board Brief'], null, null, false, 'tool-idem-1');
        $this->assertTrue($resDup['duplicate_prevented'] ?? false);

        // 3. Sensitive tool (email.send) triggers human approval gate
        $resApproval = $executor->execute($acme, $execAssistant, 'email.send', ['to' => 'client@example.com', 'subject' => 'Update']);
        $this->assertEquals('awaiting_approval', $resApproval['status']);
        $this->assertNotEmpty($resApproval['approval_request_id']);

        // 4. Unassigned tool is blocked
        $this->expectException(RuntimeException::class);
        $executor->execute($acme, $execAssistant, 'development.deploy_prod', []);
    }

    public function test_agent_runtime_executes_task_with_tool_call_loop_and_records_events(): void
    {
        $acme = Tenant::where('name', 'Acme FinTech Ltd')->firstOrFail();
        $execAssistant = Agent::where('name', 'Executive Assistant')->where('is_platform_agent', true)->firstOrFail();
        $openai = AiProvider::where('slug', 'openai')->firstOrFail();

        ProviderCredential::create([
            'tenant_id' => null,
            'ai_provider_id' => $openai->id,
            'mode' => 'platform',
            'encrypted_api_key' => 'sk-runtime-test-key',
            'key_hint' => '...-key',
            'is_active' => true,
        ]);

        // Step 1: Model invokes documents.create_report; Step 2: Model returns final summary
        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::sequence()
                ->push([
                    'choices' => [[
                        'message' => [
                            'content' => '',
                            'tool_calls' => [[
                                'id' => 'call_rpt_1',
                                'type' => 'function',
                                'function' => ['name' => 'documents.create_report', 'arguments' => '{"title":"Q4 Summary"}'],
                            ]],
                        ],
                    ]],
                    'usage' => ['prompt_tokens' => 50, 'completion_tokens' => 20, 'total_tokens' => 70],
                ], 200)
                ->push([
                    'choices' => [['message' => ['content' => 'Completed Q4 executive report.']]],
                    'usage' => ['prompt_tokens' => 80, 'completion_tokens' => 30, 'total_tokens' => 110],
                ], 200),
        ]);

        $task = Task::create([
            'tenant_id' => $acme->id,
            'agent_id' => $execAssistant->id,
            'title' => 'Prepare Q4 Executive Summary',
            'status' => 'queued',
            'requires_approval' => false,
        ]);

        $result = app(AgentRuntimeService::class)->run($execAssistant, $acme, 'Prepare Q4 executive summary report', $task);

        $this->assertEquals('completed', $result['state']);
        $this->assertEquals('Completed Q4 executive report.', $result['content']);
        $this->assertCount(1, $result['tool_results']);
        $this->assertEquals('completed', $task->fresh()->status);
        $this->assertGreaterThan(0, ExecutionEvent::withoutGlobalScope('tenant')->where('task_id', $task->id)->count());
    }

    public function test_multi_agent_delegation_and_task_dependency_enforcement(): void
    {
        $acme = Tenant::where('name', 'Acme FinTech Ltd')->firstOrFail();
        $marketing = Agent::where('name', 'Marketing Specialist')->where('is_platform_agent', true)->firstOrFail();
        $social = Agent::where('name', 'Social Media Manager')->where('is_platform_agent', true)->firstOrFail();

        $delegator = app(TaskDelegationService::class);
        $delegation = $delegator->delegate($acme, $marketing, $social, 'Create 3 LinkedIn launch posts for Q1 campaign');
        $this->assertEquals('accepted', $delegation->status);
        $this->assertNotNull($delegation->delegated_task_id);

        // Self-delegation blocked
        try {
            $delegator->delegate($acme, $marketing, $marketing, 'Loop forever');
            $this->fail('Expected circular delegation to be blocked.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Circular delegation', $e->getMessage());
        }

        // Task dependency enforcement
        $parentTask = Task::create(['tenant_id' => $acme->id, 'agent_id' => $marketing->id, 'title' => 'Parent Research', 'status' => 'queued', 'requires_approval' => false]);
        $childTask = Task::create(['tenant_id' => $acme->id, 'agent_id' => $social->id, 'depends_on_task_id' => $parentTask->id, 'title' => 'Child Campaign', 'status' => 'queued', 'requires_approval' => false]);

        $orchestrator = app(AgentOrchestrator::class);
        $this->assertFalse($orchestrator->canExecute($childTask));

        $parentTask->update(['status' => 'completed']);
        $this->assertTrue($orchestrator->canExecute($childTask->fresh()));
    }

    public function test_social_media_approval_publishing_confirmation_and_duplicate_protection(): void
    {
        $acme = Tenant::where('name', 'Acme FinTech Ltd')->firstOrFail();
        $account = SocialAccount::create([
            'tenant_id' => $acme->id,
            'platform' => 'linkedin',
            'account_name' => 'Acme FinTech Official',
            'external_account_id' => 'org_12345',
            'encrypted_access_token' => 'oauth-secret-token-xyz',
            'status' => 'connected',
        ]);

        // Encrypted token never exposed in JSON
        $this->assertArrayNotHasKey('encrypted_access_token', $account->toArray());

        $post = SocialPost::create([
            'tenant_id' => $acme->id,
            'social_account_id' => $account->id,
            'platform' => 'linkedin',
            'content_type' => 'linkedin_post',
            'caption' => 'Launching instant cross-border settlements today!',
            'hashtags' => ['#FinTech', '#Payments'],
            'status' => 'approved',
        ]);

        Http::fake([
            'https://api.linkedin.com/v2/ugcPosts' => Http::response(['id' => 'urn:li:share:998877'], 201),
        ]);

        $publisher = app(SocialPublishingService::class);
        $published = $publisher->publish($post);

        $this->assertEquals('published', $published->status);
        $this->assertEquals('urn:li:share:998877', $published->external_post_id);

        // Duplicate publish protection: second call returns already-published post without re-posting
        $again = $publisher->publish($published);
        $this->assertEquals('urn:li:share:998877', $again->external_post_id);
        Http::assertSentCount(1);
    }
}
