<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Intelligence\Analytics\BusinessIntelligenceService;
use App\Intelligence\Evaluation\AgentEvaluationService;
use App\Knowledge\Services\DocumentProcessingService;
use App\Knowledge\Services\HybridRetrievalService;
use App\Models\AgentEvaluation;
use App\Models\AgentMemory;
use App\Models\BusinessProfile;
use App\Models\KnowledgeBase;
use App\Models\KnowledgeDocument;
use App\Services\AgentEngine\AgentMemoryService;
use App\Services\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IntelligenceController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly DocumentProcessingService $docProcessor,
        private readonly HybridRetrievalService $retrieval,
        private readonly BusinessIntelligenceService $bi,
        private readonly AgentEvaluationService $evaluationService,
        private readonly AgentMemoryService $memoryService
    ) {}

    public function listKnowledgeBases(): JsonResponse
    {
        return response()->json([
            'knowledge_bases' => KnowledgeBase::withCount('documents')->latest()->get(),
        ]);
    }

    public function storeKnowledgeBase(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'department' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'classification' => ['nullable', 'in:workspace,department_restricted,agent_restricted,confidential,highly_restricted'],
            'allowed_agent_ids' => ['nullable', 'array'],
        ]);

        $kb = KnowledgeBase::create([
            ...$validated,
            'tenant_id' => $this->tenantContext->id(),
        ]);

        return response()->json(['knowledge_base' => $kb], 201);
    }

    public function reprocessDocument(int $id): JsonResponse
    {
        $doc = KnowledgeDocument::findOrFail($id);
        $chunkCount = $this->docProcessor->process($doc);

        return response()->json(['document' => $doc->fresh(), 'chunks_indexed' => $chunkCount]);
    }

    public function deleteDocument(int $id): JsonResponse
    {
        $doc = KnowledgeDocument::findOrFail($id);
        $this->docProcessor->deleteDocumentAndChunks($doc);

        return response()->json(['message' => 'Document and derived chunks deleted.']);
    }

    public function searchKnowledge(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'query' => ['required', 'string', 'max:1000'],
            'agent_id' => ['nullable', 'integer'],
            'knowledge_base_id' => ['nullable', 'integer'],
            'category' => ['nullable', 'string', 'max:80'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:20'],
        ]);

        $results = $this->retrieval->search(
            tenantId: $this->tenantContext->id(),
            query: $validated['query'],
            agentId: $validated['agent_id'] ?? null,
            knowledgeBaseId: $validated['knowledge_base_id'] ?? null,
            category: $validated['category'] ?? null,
            limit: $validated['limit'] ?? 5
        );

        return response()->json(['citations' => $results]);
    }

    public function getBusinessProfile(): JsonResponse
    {
        return response()->json(['business_profile' => BusinessProfile::first()]);
    }

    public function upsertBusinessProfile(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:150'],
            'industry' => ['nullable', 'string', 'max:100'],
            'business_description' => ['nullable', 'string'],
            'products_services' => ['nullable', 'array'],
            'target_customers' => ['nullable', 'string'],
            'business_objectives' => ['nullable', 'array'],
            'departments' => ['nullable', 'array'],
            'operating_policies' => ['nullable', 'array'],
            'terminology' => ['nullable', 'array'],
            'strategic_priorities' => ['nullable', 'array'],
        ]);

        $profile = BusinessProfile::updateOrCreate(
            ['tenant_id' => $this->tenantContext->id()],
            $validated
        );

        return response()->json(['business_profile' => $profile]);
    }

    public function listOrganizationalMemory(): JsonResponse
    {
        return response()->json([
            'memories' => AgentMemory::where('memory_type', 'organizational')->latest()->get(),
        ]);
    }

    public function storeOrganizationalMemory(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'content' => ['required', 'string', 'max:10000'],
            'tags' => ['nullable', 'array'],
        ]);

        $memory = $this->memoryService->store(
            tenantId: $this->tenantContext->id(),
            memoryType: 'organizational',
            content: $validated['content'],
            agentId: null,
            scope: 'workspace',
            title: $validated['title'],
            tags: $validated['tags'] ?? [],
            userId: $request->user()->id
        );

        return response()->json(['memory' => $memory], 201);
    }

    public function intelligenceQuery(Request $request): JsonResponse
    {
        $validated = $request->validate(['question' => ['required', 'string', 'max:1000']]);
        return response()->json($this->bi->query($this->tenantContext->id(), $validated['question']));
    }

    public function listEvaluations(): JsonResponse
    {
        return response()->json(['evaluations' => AgentEvaluation::with('runs')->latest()->get()]);
    }

    public function storeEvaluation(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'agent_id' => ['nullable', 'integer'],
            'description' => ['nullable', 'string'],
            'test_cases' => ['required', 'array', 'min:1'],
        ]);

        $eval = AgentEvaluation::create([
            ...$validated,
            'tenant_id' => $this->tenantContext->id(),
        ]);

        return response()->json(['evaluation' => $eval], 201);
    }

    public function runEvaluation(int $id): JsonResponse
    {
        $eval = AgentEvaluation::findOrFail($id);
        $run = $this->evaluationService->runEvaluation($eval);
        return response()->json(['run' => $run], 201);
    }

    public function agentPerformance(int $agentId): JsonResponse
    {
        return response()->json($this->evaluationService->agentPerformance($this->tenantContext->id(), $agentId));
    }
}
