<?php

namespace App\Knowledge\Services;

use App\Models\KnowledgeChunk;
use App\Models\KnowledgeDocument;
use Illuminate\Support\Facades\DB;

class DocumentProcessingService
{
    public function __construct(private readonly EmbeddingService $embeddingService) {}

    /**
     * Normalize, chunk, embed, and index a knowledge document.
     */
    public function process(KnowledgeDocument $document, int $chunkSize = 500, int $overlap = 80): int
    {
        $rawText = trim((string) $document->content_excerpt);
        if ($rawText === '') {
            $document->update(['status' => 'failed', 'processing_error' => 'Document contains no extractable text.']);
            return 0;
        }

        $normalized = preg_replace('/\s+/', ' ', $rawText) ?? $rawText;
        $chunks = $this->splitIntoChunks($normalized, $chunkSize, $overlap);

        DB::transaction(function () use ($document, $chunks) {
            KnowledgeChunk::withoutGlobalScope('tenant')
                ->where('knowledge_document_id', $document->id)
                ->delete();

            foreach ($chunks as $idx => $chunkText) {
                $embedded = $this->embeddingService->embed($chunkText);

                KnowledgeChunk::create([
                    'tenant_id' => $document->tenant_id,
                    'knowledge_document_id' => $document->id,
                    'knowledge_base_id' => $document->knowledge_base_id,
                    'chunk_index' => $idx,
                    'section_label' => 'Section ' . ($idx + 1),
                    'content' => $chunkText,
                    'token_count' => max(1, (int) ceil(strlen($chunkText) / 4)),
                    'embedding_provider' => $embedded['provider'],
                    'embedding_model' => $embedded['model'],
                    'embedding_vector' => $embedded['vector'],
                ]);
            }

            $document->update([
                'status' => 'ready',
                'processing_error' => null,
            ]);
        });

        return count($chunks);
    }

    public function deleteDocumentAndChunks(KnowledgeDocument $document): void
    {
        DB::transaction(function () use ($document) {
            KnowledgeChunk::withoutGlobalScope('tenant')
                ->where('knowledge_document_id', $document->id)
                ->delete();
            $document->delete();
        });
    }

    private function splitIntoChunks(string $text, int $chunkSize, int $overlap): array
    {
        $len = strlen($text);
        if ($len <= $chunkSize) {
            return [$text];
        }

        $chunks = [];
        $offset = 0;
        while ($offset < $len) {
            $chunks[] = trim(substr($text, $offset, $chunkSize));
            $offset += max(1, $chunkSize - $overlap);
        }

        return array_values(array_filter($chunks));
    }
}
