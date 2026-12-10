<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Limits;

/** Estimated cost in USD, from config('ai-assistant.pricing'): USD per million tokens in and out. */
final class CostEstimator
{
    public function estimate(?string $model, int $tokensIn, int $tokensOut): float
    {
        $pricing = (array) config('ai-assistant.pricing', []);
        $price = $pricing[$model ?? ''] ?? $pricing['*'] ?? [0, 0];
        [$in, $out] = is_array($price) ? array_values($price) + [0, 0] : [0, 0];

        return round(($tokensIn * (float) $in + $tokensOut * (float) $out) / 1_000_000, 6);
    }
}
