<?php

namespace App\Knowledge\Contracts;

interface EmbeddingProviderInterface
{
    public function providerName(): string;

    public function modelName(): string;

    /** @return array<float> */
    public function embed(string $text): array;
}
