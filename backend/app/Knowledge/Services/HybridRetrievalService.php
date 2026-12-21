<?php

namespace App\Knowledge\Services;

use App\Models\KnowledgeChunk;
use Illuminate\Support\Collection;

class HybridRetrievalService
{
    public function __construct(private readonly EmbeddingService $embeddingService) {}

    /**
     * Hybrid search (semantic vector similarity + keyword overlap) with strict tenant
     * and document-level permission enforcement and source citations.
     */
    public function search(
        int $tenantId,
        string $query,
        ?int $agentId = null,
        ?int $knowledgeBaseId = null,
        ?string $category = null,
        int $limit = 5
    ): Collection {
        $queryVec = $this->embeddingService->embed($query)['vector'];
        $queryTerms = array_unique(preg_split('/[^a-z0-9]+/i', strtolower($query), -1, PREG_SPLIT_NO_EMPTY) ?: []);

        $chunkQuery = KnowledgeChunk::withoutGlobalScope('tenant')
            ->with('document:id,title,file_name,category,classification,allowed_agent_ids')
            ->where('tenant_id', $tenantId);

        if ($knowledgeBaseId !== null) {
            $chunkQuery->where('knowledge_base_id', $knowledgeBaseId);
        }

        $chunks = $chunkQuery->limit(250)->get();

        // Filter by document permissions & optional category
        $permitted = $chunks->filter(function (KnowledgeChunk $chunk) use ($agentId, $category) {
            $doc = $chunk->document;
            if (! $doc) {
                return false;
            }
            if ($category && $doc->category !== $category) {
                return false;
            }
            if ($doc->classification === 'highly_restricted' || $doc->classification === 'agent_restricted') {
                $allowed = $doc->allowed_agent_ids ?? [];
                if ($agentId === null || ! in_array($agentId, $allowed, false)) {
                    return false;
                }
            }
            return true;
        });

        // Hybrid scoring & reranking
        return $permitted->map(function (KnowledgeChunk $chunk) use ($queryVec, $queryTerms) {
            $semanticScore = $this->embeddingService->cosineSimilarity($queryVec, $chunk->embedding_vector ?? []);

            $lowerContent = strtolower($chunk->content);
            $matchedTerms = 0;
            foreach ($queryTerms as $term) {
                if (str_contains($lowerContent, $term)) {
                    $matchedTerms++;
                }
            }
            $keywordScore = count($queryTerms) > 0 ? ($matchedTerms / count($queryTerms)) : 0.0;
            $hybridScore = round(($semanticScore * 0.65) + ($keywordScore * 0.35), 4);

            return [
                'chunk_id' => $chunk->id,
                'document_id' => $chunk->knowledge_document_id,
                'document_title' => $chunk->document?->title,
                'source_file' => $chunk->document?->file_name,
                'section' => $chunk->section_label,
                'excerpt' => $chunk->content,
                'relevance_score' => $hybridScore,
                'semantic_score' => $semanticScore,
                'keyword_score' => round($keywordScore, 4),
            ];
        })
            ->filter(fn (array $item) => $item['relevance_score'] > 0)
            ->sortByDesc('relevance_score')
            ->take($limit)
            ->values();
    }
}
