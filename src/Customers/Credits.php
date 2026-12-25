<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers;

use Illuminate\Support\Str;
use Sunrice\AiAssistant\Customers\Chat\CustomerAgent;

/** What a step costs: credits for the customer, and money for staff (config ai-assistant.customers). */
final class Credits
{
    /** Tokens of the rules, a few tools and a short question. */
    private const ASKED = 1000;

    /** Rounded up, so that nothing is free. */
    public static function of(string $model, int $tokensIn, int $tokensOut): int
    {
        $weight = self::for('weights', $model) ?? ['in' => 1, 'out' => 4];

        return (int) ceil(round(($tokensIn * $weight['in'] + $tokensOut * $weight['out']) / 1000, 6));
    }

    /**
     * What has to be left before an answer starts, so what a month has to have
     * at least: the rules and the question, and all that the model may write.
     * More tools and a longer chat need more. Null without a model.
     *
     * @param  list<array{provider: string, model: string}>  $chain
     */
    public static function forAnAnswer(array $chain): ?int
    {
        return $chain === [] ? null : max(1, self::of($chain[0]['model'], self::ASKED, CustomerAgent::maxTokensPerStep()));
    }

    /** In the currency of the config, or null when it has no price for this model. */
    public static function cost(string $model, int $tokensIn, int $tokensOut): ?float
    {
        $price = self::for('prices', $model);

        return $price === null ? null : ($tokensIn * $price['in'] + $tokensOut * $price['out']) / 1_000_000;
    }

    /**
     * Of the names that fit the model, the longest: "anthropic/claude-haiku-5.5" comes before "anthropic/*", and that before "*".
     *
     * @return array{in: float, out: float}|null
     */
    private static function for(string $what, string $model): ?array
    {
        $all = (array) config("ai-assistant.customers.{$what}", []);
        $fits = array_filter(array_map(strval(...), array_keys($all)), fn (string $name): bool => $name === $model || Str::is($name, $model));
        usort($fits, fn (string $a, string $b): int => [$b === $model, strlen($b)] <=> [$a === $model, strlen($a)]);
        $found = $fits === [] ? null : $all[$fits[0]];

        return is_array($found) && is_numeric($found['in'] ?? null) && is_numeric($found['out'] ?? null)
            ? ['in' => max(0.0, (float) $found['in']), 'out' => max(0.0, (float) $found['out'])] : null;
    }
}
