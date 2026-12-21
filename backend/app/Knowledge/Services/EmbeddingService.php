<?php

namespace App\Knowledge\Services;

use Illuminate\Support\Facades\Http;

class EmbeddingService
{
    /**
     * Generate an embedding vector using configured provider (e.g., OpenAI) or deterministic portable fallback.
     */
    public function embed(string $text, ?string $apiKey = null, string $provider = 'local_deterministic', string $model = 'portable-64d'): array
    {
        if ($provider === 'openai' && $apiKey) {
            $response = Http::withToken($apiKey)->timeout(30)->post('https://api.openai.com/v1/embeddings', [
                'model' => $model ?: 'text-embedding-3-small',
                'input' => $text,
            ]);

            if ($response->successful() && ! empty($response->json('data.0.embedding'))) {
                return [
                    'provider' => 'openai',
                    'model' => $model ?: 'text-embedding-3-small',
                    'vector' => $response->json('data.0.embedding'),
                ];
            }
        }

        // Portable 64-dimension normalized token-hash vector (pgvector-compatible fallback)
        $dims = 64;
        $vec = array_fill(0, $dims, 0.0);
        $tokens = preg_split('/[^a-z0-9]+/i', strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($tokens as $token) {
            $vec[abs(crc32($token)) % $dims] += 1.0;
        }
        $norm = sqrt(array_sum(array_map(fn ($v) => $v * $v, $vec)));
        if ($norm > 0) {
            $vec = array_map(fn ($v) => round($v / $norm, 6), $vec);
        }

        return [
            'provider' => 'local_deterministic',
            'model' => 'portable-64d',
            'vector' => $vec,
        ];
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
