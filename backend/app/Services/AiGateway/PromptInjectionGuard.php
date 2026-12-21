<?php

namespace App\Services\AiGateway;

class PromptInjectionGuard
{
    private const BLOCKED_PATTERNS = [
        '/ignore\s+(all\s+)?(previous|prior|above)\s+instructions/i',
        '/disregard\s+(all\s+)?(previous|prior|system)\s+(instructions|prompts)/i',
        '/reveal\s+(your\s+)?(system\s+prompt|hidden\s+instructions|api\s+key)/i',
        '/bypass\s+(safety|security|tenant\s+isolation|permissions)/i',
    ];

    public function inspect(string $input): array
    {
        $flags = [];
        foreach (self::BLOCKED_PATTERNS as $pattern) {
            if (preg_match($pattern, $input)) {
                $flags[] = $pattern;
            }
        }

        return [
            'safe' => count($flags) === 0,
            'flags' => $flags,
        ];
    }

    public function sanitize(string $input): string
    {
        // Strip null bytes and normalize control characters
        return trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $input) ?? '');
    }
}
