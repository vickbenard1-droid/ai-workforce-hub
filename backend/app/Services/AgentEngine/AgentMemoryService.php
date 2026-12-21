<?php

namespace App\Services\AgentEngine;

use App\Models\AgentMemory;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class AgentMemoryService
{
    public const VALID_TYPES = ['session', 'episodic', 'semantic', 'procedural', 'organizational'];

    public function store(
        int $tenantId,
        string $memoryType,
        string $content,
        ?int $agentId = null,
        string $scope = 'agent',
        ?string $title = null,
        array $tags = [],
        ?int $userId = null,
        ?CarbonInterface $expiresAt = null
    ): AgentMemory {
        if (! in_array($memoryType, self::VALID_TYPES, true)) {
            throw new \InvalidArgumentException("Invalid memory type [{$memoryType}].");
        }

        return AgentMemory::create([
            'tenant_id' => $tenantId,
            'agent_id' => $scope === 'workspace' ? null : $agentId,
            'created_by_user_id' => $userId,
            'memory_type' => $memoryType,
            'scope' => $scope,
            'title' => $title,
            'content' => $content,
            'embedding_vector' => $this->generateEmbedding($content),
            'tags' => $tags,
            'relevance_score' => 1.0,
            'expires_at' => $expiresAt,
        ]);
    }

    /**
     * Retrieve tenant-isolated memories for an agent (agent-specific + shared workspace memories)
     * ranked by cosine similarity against the query.
     */
    public function retrieve(
        int $tenantId,
        ?int $agentId,
        string $query,
        array $types = [],
        int $limit = 6
    ): Collection {
        $q = AgentMemory::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->where(function ($sub) use ($agentId) {
                $sub->where('scope', 'workspace');
                if ($agentId !== null) {
                    $sub->orWhere('agent_id', $agentId);
                }
            })
            ->where(function ($sub) {
                $sub->whereNull('expires_at')->orWhere('expires_at', '>', now());
            });

        if (! empty($types)) {
            $q->whereIn('memory_type', $types);
        }

        $queryVector = $this->generateEmbedding($query);
        $memories = $q->latest()->limit(100)->get();

        return $memories->map(function (AgentMemory $m) use ($queryVector) {
            $vec = is_array($m->embedding_vector) ? $m->embedding_vector : $this->generateEmbedding($m->content);
            $m->computed_similarity = $this->cosineSimilarity($queryVector, $vec);
            return $m;
        })
            ->sortByDesc('computed_similarity')
            ->take($limit)
            ->values();
    }

    /**
     * Deterministic 32-dimension normalized token-hash embedding for fast portable semantic similarity.
     * In production PostgreSQL with pgvector, this can be swapped for an external embedding provider.
     */
    public function generateEmbedding(string $text): array
    {
        $dims = 32;
        $vec = array_fill(0, $dims, 0.0);
        $tokens = preg_split('/[^a-z0-9]+/i', strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        foreach ($tokens as $token) {
            $hash = crc32($token);
            $idx = abs($hash) % $dims;
            $vec[$idx] += 1.0;
        }

        $norm = sqrt(array_sum(array_map(fn ($v) => $v * $v, $vec)));
        if ($norm > 0) {
            $vec = array_map(fn ($v) => round($v / $norm, 6), $vec);
        }

        return $vec;
    }

    public function cosineSimilarity(array $a, array $b): float
    {
        $dot = 0.0;
        $len = min(count($a), count($b));
        for ($i = 0; $i < $len; $i++) {
            $dot += ((float) $a[$i]) * ((float) $b[$i]);
        }

        return round($dot, 6);
    }
}
