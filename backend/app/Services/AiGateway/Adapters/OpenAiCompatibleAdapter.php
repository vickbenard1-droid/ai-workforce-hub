<?php

namespace App\Services\AiGateway\Adapters;

/**
 * Generic OpenAI-compatible provider adapter (e.g., Together, Groq, vLLM, Fireworks, Azure OpenAI-compatible).
 */
class OpenAiCompatibleAdapter extends OpenAiAdapter
{
    public function __construct(string $providerSlug = 'openai_compatible', ?string $baseUrl = null)
    {
        parent::__construct($providerSlug, $baseUrl);
    }
}
