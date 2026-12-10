<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Agent;

/**
 * The models the assistant may use: the default, the ones the picker
 * offers, and the fallbacks tried in order when one fails. laravel/ai
 * fails over between providers by name, so each step of a chain is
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

    /** "provider:model" of the default model. */
    public function defaultKey(): string
    {
        return self::key((string) config('ai-assistant.default.provider'), (string) config('ai-assistant.default.model'));
    }

    public static function key(string $provider, string $model): string
    {
        return $provider.':'.$model;
    }

    /**
     * What the model picker offers: the default first, then config('ai-assistant.models').
     *
     * @return list<array{key: string, label: string, provider: string, model: string, available: bool}>
     */
    public function options(): array
    {
        $options = [];
        $default = ['provider' => (string) config('ai-assistant.default.provider'), 'model' => (string) config('ai-assistant.default.model')];
        $models = (array) config('ai-assistant.models', []);
        $label = array_search($default, $models, true);
        $all = [is_string($label) ? $label : $default['model'] => $default] + $models;
        foreach ($all as $name => $entry) {
            if (! is_array($entry) || ! isset($entry['provider'], $entry['model'])) {
                continue;
            }
            $key = self::key((string) $entry['provider'], (string) $entry['model']);
            if (isset($options[$key])) {
                continue;
            }
            $options[$key] = ['key' => $key, 'label' => is_string($name) ? $name : (string) $entry['model'],
                'provider' => (string) $entry['provider'], 'model' => (string) $entry['model'], 'available' => $this->usable((string) $entry['provider'])];
        }

        return array_values($options);
    }

    /** Whether the picker offers this "provider:model". */
    public function allowed(string $key): bool
    {
        return collect($this->options())->contains('key', $key);
    }

    /**
     * The chosen model, then the fallbacks, each once, without providers lacking a key.
     *
     * @return list<array{provider: string, model: string}>
     */
    public function chain(?string $choice = null): array
    {
        $first = $choice !== null && $this->allowed($choice) ? $choice : $this->defaultKey();
        [$provider, $model] = explode(':', $first, 2);
        $steps = [['provider' => $provider, 'model' => $model]];
        foreach ((array) config('ai-assistant.fallbacks', []) as $fallback) {
            if (is_array($fallback) && isset($fallback['provider'], $fallback['model'])) {
                $steps[] = ['provider' => (string) $fallback['provider'], 'model' => (string) $fallback['model']];
            }
        }
        $seen = [];

        return array_values(array_filter($steps, function (array $step) use (&$seen): bool {
            $key = self::key($step['provider'], $step['model']);
            if (isset($seen[$key]) || ! $this->usable($step['provider'])) {
                return false;
            }

            return $seen[$key] = true;
        }));
    }

    /**
     * Registers each step as a laravel/ai provider and returns them as
     * laravel/ai's failover list: alias => model.
     *
     * @param  list<array{provider: string, model: string}>  $chain
     * @return array<string, string>
     */
    public function register(array $chain): array
    {
        $list = [];
        foreach ($chain as $index => $step) {
            $alias = self::ALIAS.$index;
            $config = (array) config("ai-assistant.providers.{$step['provider']}");
            $config['timeout'] = (int) config('ai-assistant.timeout', 90);
            config(["ai.providers.{$alias}" => ['name' => $alias] + $config]);
            $list[$alias] = $step['model'];
        }

        return $list;
    }

    /** The chain step an alias stands for (0 is the chosen model). */
    public static function indexOf(?string $alias): int
    {
        return $alias !== null && str_starts_with($alias, self::ALIAS) ? (int) substr($alias, strlen(self::ALIAS)) : 0;
    }
}
