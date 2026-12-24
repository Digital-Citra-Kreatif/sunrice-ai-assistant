<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers;

use Illuminate\Support\Str;

/** Who gets the messages: the companies behind a model and its fallbacks, for people to read. */
final class Companies
{
    private const NAMES = [
        'anthropic' => 'Anthropic', 'deepseek' => 'DeepSeek', 'gemini' => 'Google', 'google' => 'Google', 'groq' => 'Groq', 'meta' => 'Meta', 'meta-llama' => 'Meta',
        'mistral' => 'Mistral AI', 'mistralai' => 'Mistral AI', 'ollama' => 'Ollama', 'openai' => 'OpenAI', 'openrouter' => 'OpenRouter', 'qwen' => 'Alibaba', 'x-ai' => 'xAI', 'xai' => 'xAI',
    ];

    /**
     * @param  list<array{provider: string, model: string}>  $chain
     * @return list<string>
     */
    public static function behind(array $chain): array
    {
        $names = [];
        foreach ($chain as ['provider' => $provider, 'model' => $model]) {
            $config = (array) config("ai-assistant.providers.{$provider}");
            $driver = is_string($config['driver'] ?? null) ? $config['driver'] : '';
            $names[] = match (true) {
                is_string($config['company'] ?? null) && $config['company'] !== '' => $config['company'],
                // Any server: its address says more than the name the config gives it.
                $driver === 'openai-compatible' => (string) (parse_url((string) ($config['url'] ?? ''), PHP_URL_HOST) ?: $provider),
                default => self::name($driver),
            };
            if ($driver === 'openrouter' && str_contains($model, '/')) {
                $names[] = self::name(ltrim(Str::before($model, '/'), '~'));
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * Free models may keep what they get, to train on.
     *
     * @param  list<array{provider: string, model: string}>  $chain
     */
    public static function haveFree(array $chain): bool
    {
        return array_any($chain, fn (array $step): bool => str_ends_with($step['model'], ':free'));
    }

    private static function name(string $key): string
    {
        return self::NAMES[$key] ?? Str::headline($key);
    }
}
