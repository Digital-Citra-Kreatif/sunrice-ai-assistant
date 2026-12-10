<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Agent;

/**
 * The tiers the admin chooses from (config('ai-assistant.tiers'): a label,
 * a provider and model, and fallbacks), and the chain of models a tier
 * stands for. The admin only ever sees a tier's label.
 *
 * laravel/ai addresses providers by name, so each step of a chain is
 * registered as a provider of its own (ai-assistant-0, -1 …), which also
 * lets one provider (OpenRouter) serve several models in a chain.
 */
final class ModelChain
{
    public const ALIAS = 'ai-assistant-';

    /** Whether a configured provider can be used (it has a key, or needs none). */
    public function usable(string $provider): bool
    {
        $config = config("ai-assistant.providers.{$provider}");
        if (! is_array($config) || ! is_string($config['driver'] ?? null)) {
            return false;
        }
        if ($config['driver'] === 'ollama') {
            return true;
        }
        if ($config['driver'] === 'openai-compatible' && blank($config['url'] ?? null)) {
            return false;
        }

        return filled($config['key'] ?? null);
    }

    /**
     * The configured tiers with a model.
     *
     * @return array<string, array{label: string, provider: string, model: string, fallbacks: list<array{provider: string, model: string}>}>
     */
    public function tiers(): array
    {
        $tiers = [];
        foreach ((array) config('ai-assistant.tiers', []) as $key => $tier) {
            if (! is_string($key) || ! is_array($tier) || ! is_string($tier['provider'] ?? null) || ! is_string($tier['model'] ?? null) || $tier['model'] === '') {
                continue;
            }
            $fallbacks = [];
            foreach ((array) ($tier['fallbacks'] ?? []) as $fallback) {
                if (is_array($fallback) && is_string($fallback['provider'] ?? null) && is_string($fallback['model'] ?? null)) {
                    $fallbacks[] = ['provider' => $fallback['provider'], 'model' => $fallback['model']];
                }
            }
            $tiers[$key] = ['label' => is_string($tier['label'] ?? null) ? $tier['label'] : ucfirst($key),
                'provider' => $tier['provider'], 'model' => $tier['model'], 'fallbacks' => $fallbacks];
        }

        return $tiers;
    }

    /** The default tier's key: config('ai-assistant.default'), else the first tier. */
    public function defaultTier(): string
    {
        $tiers = $this->tiers();
        $default = config('ai-assistant.default');

        return is_string($default) && isset($tiers[$default]) ? $default : (string) (array_key_first($tiers) ?? '');
    }

    /**
     * What the tier picker offers: key and label only, and whether any of its models has a key.
     *
     * @return list<array{key: string, label: string, available: bool}>
     */
    public function options(): array
    {
        $options = [];
        foreach ($this->tiers() as $key => $tier) {
            $options[] = ['key' => $key, 'label' => $tier['label'], 'available' => $this->chain($key) !== []];
        }

        return $options;
    }

    public function allowed(?string $tier): bool
    {
        return $tier !== null && isset($this->tiers()[$tier]);
    }

    /**
     * The tier's model, then its fallbacks, each once, without providers lacking a key.
     *
     * @return list<array{provider: string, model: string}>
     */
    public function chain(?string $tier = null): array
    {
        $tiers = $this->tiers();
        $chosen = $tiers[$this->allowed($tier) ? (string) $tier : $this->defaultTier()] ?? null;
        if ($chosen === null) {
            return [];
        }
        $seen = [];

        return array_values(array_filter([['provider' => $chosen['provider'], 'model' => $chosen['model']], ...$chosen['fallbacks']],
            function (array $step) use (&$seen): bool {
                $key = $step['provider'].':'.$step['model'];
                if (isset($seen[$key]) || ! $this->usable($step['provider'])) {
                    return false;
                }

                return $seen[$key] = true;
            }));
    }

    /**
     * Registers each step as a laravel/ai provider and returns them as
     * laravel/ai's provider list: alias => model.
     *
     * @param  list<array{provider: string, model: string}>  $chain
     * @return array<string, string>
     */
    public function register(array $chain, int $offset = 0): array
    {
        $list = [];
        foreach ($chain as $index => $step) {
            $alias = self::ALIAS.($index + $offset);
            $config = (array) config("ai-assistant.providers.{$step['provider']}");
            $config['timeout'] = (int) config('ai-assistant.timeout', 90);
            config(["ai.providers.{$alias}" => ['name' => $alias] + $config]);
            $list[$alias] = $step['model'];
        }

        return $list;
    }

    /** The chain step an alias stands for (0 is the tier's own model). */
    public static function indexOf(?string $alias): int
    {
        return $alias !== null && str_starts_with($alias, self::ALIAS) ? (int) substr($alias, strlen(self::ALIAS)) : 0;
    }
}
