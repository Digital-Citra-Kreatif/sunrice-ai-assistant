<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Support;

use Sunrice\AiAssistant\Guard\Redactor;

/** What changed between two values, for a change card: field (dot path), before, after. */
final class Diff
{
    public const MAX_ROWS = 40;

    public const MAX_CHARS = 400;

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return list<array{field: string, before: string|null, after: string|null}>
     */
    public static function rows(array $before, array $after): array
    {
        $a = self::flatten($before);
        $b = self::flatten($after);
        $rows = [];
        foreach (array_unique([...array_keys($a), ...array_keys($b)]) as $field) {
            $old = $a[$field] ?? null;
            $new = $b[$field] ?? null;
            if ($old === $new) {
                continue;
            }
            $rows[] = ['field' => (string) $field, 'before' => self::show($old), 'after' => self::show($new)];
            if (count($rows) >= self::MAX_ROWS) {
                break;
            }
        }

        return $rows;
    }

    /** @return array<string, mixed> */
    public static function flatten(mixed $value, string $prefix = '', int $depth = 0): array
    {
        if (! is_array($value) || $value === [] || $depth >= 5) {
            return $prefix === '' ? [] : [$prefix => is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $value];
        }
        $out = [];
        foreach ($value as $key => $item) {
            $out += self::flatten($item, $prefix === '' ? (string) $key : $prefix.'.'.$key, $depth + 1);
        }

        return $out;
    }

    private static function show(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $text = match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        };
        $text = Redactor::text($text);

        return mb_strlen($text) > self::MAX_CHARS ? mb_substr($text, 0, self::MAX_CHARS).'…' : $text;
    }
}
