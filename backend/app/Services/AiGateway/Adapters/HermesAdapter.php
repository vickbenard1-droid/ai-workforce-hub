<?php

namespace App\Services\AiGateway\Adapters;

/**
 * Hermes AI Adapter (Nous Research / OpenAI-compatible inference interface).
 * Endpoint is configurable per deployment via ai_providers.base_url.
 */
class HermesAdapter extends OpenAiAdapter
{
    protected string $providerSlug = 'hermes';
    protected string $defaultBaseUrl = 'https://inference-api.nousresearch.com/v1';
}
