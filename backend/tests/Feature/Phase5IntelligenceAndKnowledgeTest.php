<?php

namespace Tests\Feature;

use App\Intelligence\Analytics\BusinessIntelligenceService;
use App\Intelligence\Evaluation\AgentEvaluationService;
use App\Knowledge\Services\DocumentProcessingService;
use App\Knowledge\Services\HybridRetrievalService;
use App\Models\Agent;
use App\Models\AgentEvaluation;
use App\Models\BusinessEntity;
use App\Models\BusinessEntityRelationship;
use App\Models\KnowledgeBase;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeDocument;
use App\Models\Tenant;
use App\Services\AgentEngine\AgentMemoryService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Phase5IntelligenceAndKnowledgeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_document_processing_hybrid_rag_citations_permissions_and_cascading_delete(): void
    {
        $acme = Tenant::where('name', 'Acme FinTech Ltd')->firstOrFail();
        $nova = Tenant::where('name', 'Nova Health Systems')->firstOrFail();
        $financeAgent = Agent::where('name', 'Finance Analyst')->where('is_platform_agent', true)->firstOrFail();
        $marketingAgent = Agent::where('name', 'Marketing Specialist')->where('is_platform_agent', true)->firstOrFail();

        $kb = KnowledgeBase::create([
            'tenant_id' => $acme->id,
            'name' => 'Finance Policies',
            'department' => 'Finance',
            'classification' => 'workspace',
        ]);

        // Public workspace doc
        $publicDoc = KnowledgeDocument::create([
            'tenant_id' => $acme->id,
            'knowledge_base_id' => $kb->id,
            'title' => 'Refund & Settlement Policy',
            'file_name' => 'refund-policy.pdf',
            'category' => 'Finance',
            'classification' => 'workspace',
            'content_excerpt' => 'Acme settles merchant payouts within 24 hours and processes verified refunds within 3 business days.',
            'status' => 'processing',
        ]);

        // Agent-restricted confidential doc (only Finance Analyst allowed)
        $secretDoc = KnowledgeDocument::create([
            'tenant_id' => $acme->id,
            'knowledge_base_id' => $kb->id,
            'title' => 'Executive Compensation & Margin Sheet',
            'file_name' => 'exec-margins.xlsx',
            'category' => 'Finance',
            'classification' => 'highly_restricted',
            'allowed_agent_ids' => [$financeAgent->id],
            'content_excerpt' => 'Confidential Q4 gross margin target is 68.5 percent across enterprise merchant accounts.',
            'status' => 'processing',
        ]);

        $processor = app(DocumentProcessingService::class);
        $this->assertGreaterThan(0, $processor->process($publicDoc));
        $this->assertGreaterThan(0, $processor->process($secretDoc));

        $retrieval = app(HybridRetrievalService::class);

        // 1. Authorized agent retrieves restricted doc with accurate citations
        $finResults = $retrieval->search($acme->id, 'gross margin target', $financeAgent->id);
        $this->assertTrue($finResults->contains('document_title', 'Executive Compensation & Margin Sheet'));
        $this->assertNotEmpty($finResults->first()['section']);

        // 2. Unauthorized agent MUST NOT retrieve restricted doc
        $mktResults = $retrieval->search($acme->id, 'gross margin target', $marketingAgent->id);
        $this->assertFalse($mktResults->contains('document_title', 'Executive Compensation & Margin Sheet'));

        // 3. Cross-tenant isolation: Nova retrieves 0 Acme chunks
        $novaResults = $retrieval->search($nova->id, 'merchant payouts', $financeAgent->id);
        $this->assertCount(0, $novaResults);

        // 4. Cascading deletion removes derived chunks
        $processor->deleteDocumentAndChunks($publicDoc);
        $this->assertEquals(0, KnowledgeChunk::withoutGlobalScope('tenant')->where('knowledge_document_id', $publicDoc->id)->count());
    }

    public function test_organizational_memory_and_business_entity_relationships(): void
    {
        $acme = Tenant::where('name', 'Acme FinTech Ltd')->firstOrFail();

        $mem = app(AgentMemoryService::class)->store(
            tenantId: $acme->id,
            memoryType: 'organizational',
            content: 'Acme operates under CBN and FCA cross-border payment licensing.',
            agentId: null,
            scope: 'workspace',
            title: 'Regulatory Licensing'
        );
        $this->assertEquals('organizational', $mem->memory_type);

        $customer = BusinessEntity::create(['tenant_id' => $acme->id, 'entity_type' => 'customer', 'name' => 'GlobalMart PLC']);
        $product = BusinessEntity::create(['tenant_id' => $acme->id, 'entity_type' => 'product', 'name' => 'Instant Settlement API']);
        $rel = BusinessEntityRelationship::create([
            'tenant_id' => $acme->id,
            'from_entity_id' => $customer->id,
            'to_entity_id' => $product->id,
            'relationship_type' => 'subscribed_to',
        ]);

        $this->assertEquals('subscribed_to', $rel->relationship_type);
        $this->assertEquals(1, $customer->outgoingRelationships()->count());
    }

    public function test_grounded_business_intelligence_and_agent_evaluation_regression_detection(): void
    {
        $acme = Tenant::where('name', 'Acme FinTech Ltd')->firstOrFail();
        $financeAgent = Agent::where('name', 'Finance Analyst')->where('is_platform_agent', true)->firstOrFail();

        // BI query returns verified metrics and flags missing docs instead of fabricating figures
        $biResult = app(BusinessIntelligenceService::class)->query($acme->id, 'How did Q4 sales perform?');
        $this->assertEquals('verified_workspace_records_only', $biResult['data_integrity']);
        $this->assertArrayHasKey('total_tasks', $biResult['grounded_metrics']);

        // Agent Evaluation & Regression Detection
        $eval = AgentEvaluation::create([
            'tenant_id' => $acme->id,
            'agent_id' => $financeAgent->id,
            'name' => 'Finance Policy Accuracy Suite',
            'test_cases' => [
                ['prompt' => 'State refund window', 'expected_keywords' => ['3 business days'], 'simulated_output' => 'Verified refunds take 3 business days.'],
                ['prompt' => 'State payout SLA', 'expected_keywords' => ['24 hours'], 'simulated_output' => 'Payouts settle within 24 hours.'],
            ],
        ]);

        $evalService = app(AgentEvaluationService::class);

        // Run 1: 100% pass, no regression
        $run1 = $evalService->runEvaluation($eval);
        $this->assertEquals(100.0, (float) $run1->score_percentage);
        $this->assertFalse($run1->regression_detected);

        // Run 2: Simulated degraded output -> 50% score, regression_detected = true
        $run2 = $evalService->runEvaluation($eval, fn ($prompt) => str_contains($prompt, 'refund') ? '3 business days' : 'Unknown');
        $this->assertEquals(50.0, (float) $run2->score_percentage);
        $this->assertTrue($run2->regression_detected);
    }
}
