<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Changes;

use Illuminate\Support\Str;
use Sunrice\AiAssistant\Guard\Redactor;
use Sunrice\AiAssistant\Support\Diff;
use Sunrice\Cms\Models\EntryTranslation;

/**
 * What one tool call changed (ChangeJournal): models with their values
 * before and after, settings rows, files. It is the change's undo
 * snapshot, and gives the rows its card shows.
 */
final class Journal
{
    /** Sign-ins and locks of accounts: never kept, and never put back from an older change. */
    private const SIGN_IN = ['table' => 'sunrice_account_security', 'column' => 'remember_token'];

    /** @var list<array<string, mixed>> */
    public readonly array $models;

    /**
     * @param  list<array<string, mixed>>  $models  class, connection, table, key_name, key, op (created|updated|deleted), before, after
     * @param  list<array{key: string, before: string|null, after: string|null}>  $settings
     * @param  list<array{key: string, path: string, before: string|null, after: string|null}>  $files
     */
    public function __construct(array $models = [], public readonly array $settings = [], public readonly array $files = [])
    {
        $this->models = array_values(array_filter(array_map(self::withoutSignIn(...), $models)));
    }

    /**
     * @param  array<string, mixed>  $model
     * @return array<string, mixed>|null null when nothing else changed
     */
    private static function withoutSignIn(array $model): ?array
    {
        if ($model['table'] === self::SIGN_IN['table']) {
            return null;
        }
        $column = self::SIGN_IN['column'];
        if (! array_key_exists($column, (array) $model['before'] + (array) $model['after'])) {
            return $model;
        }
        foreach (['before', 'after'] as $side) {
            if (is_array($model[$side])) {
                unset($model[$side][$column]);
            }
        }

        return $model['op'] === 'updated' && array_diff(array_keys($model['after']), ['updated_at']) === [] ? null : $model;
    }

    public function isEmpty(): bool
    {
        return $this->models === [] && $this->settings === [] && $this->files === [];
    }

    /** @return array{models: list<array<string, mixed>>, settings: list<array<string, mixed>>, files: list<array<string, mixed>>} */
    public function toArray(): array
    {
        return ['models' => $this->models, 'settings' => $this->settings, 'files' => $this->files];
    }

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        return new self(array_values((array) ($data['models'] ?? [])), array_values((array) ($data['settings'] ?? [])), array_values((array) ($data['files'] ?? [])));
    }

    /**
     * What the card shows: field, before, after. With more than one record
     * changed, each field is prefixed with what it belongs to.
     *
     * @return list<array{field: string, before: string|null, after: string|null}>
     */
    public function rows(): array
    {
        $groups = [];
        foreach ($this->models as $model) {
            if (self::hiddenModel($model)) {
                continue;
            }
            [$before, $after] = self::visible($model);
            $rows = Diff::rows(Redactor::data($before), Redactor::data($after));
            if ($model['op'] === 'deleted' && $rows === []) {
                $rows = [['field' => 'deleted', 'before' => 'kept', 'after' => 'deleted']];
            }
            if ($rows !== []) {
                $groups[] = [self::label($model), $rows];
            }
        }
        foreach ($this->settings as $setting) {
            $rows = Diff::rows(Redactor::data(self::decode($setting['before']) ?? []), Redactor::data(self::decode($setting['after']) ?? []));
            if ($rows !== []) {
                $groups[] = ['Settings: '.$setting['key'], $rows];
            }
        }

        $out = [];
        foreach ($groups as [$label, $rows]) {
            foreach ($rows as $row) {
                $out[] = count($groups) > 1 ? ['field' => $label.' · '.$row['field'], 'before' => $row['before'], 'after' => $row['after']] : $row;
            }
        }

        return array_slice($out, 0, Diff::MAX_ROWS);
    }

    /**
     * Book-keeping models (revision snapshots, media/reference indexes) kept in
     * the undo snapshot but omitted from the change card's diff rows.
     *
     * @param  array<string, mixed>  $model
     */
    public static function hiddenModel(array $model): bool
    {
        $class = (string) ($model['class'] ?? '');
        foreach ((array) config('ai-assistant.journal.hidden_models', ['Sunrice\\Cms\\Models\\Revision']) as $hiddenClass) {
            if (is_string($hiddenClass) && $hiddenClass !== '' && $class !== '' && is_a($class, $hiddenClass, true)) {
                return true;
            }
        }
        $table = (string) preg_replace('/^.*\./', '', (string) ($model['table'] ?? ''));
        $hiddenTables = (array) config('ai-assistant.journal.hidden_tables', ['sunrice_revisions', 'sunrice_media_usages', 'sunrice_references']);

        return $table !== '' && in_array($table, $hiddenTables, true);
    }

    /**
     * The model's values the card compares: decoded, without columns that
     * change with every save; an entry translation as its draft (title,
     * slug, fields) and status.
     *
     * @param  array<string, mixed>  $model
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private static function visible(array $model): array
    {
        $hidden = (array) config('ai-assistant.journal.hidden', []);
        $sides = [];
        foreach ([(array) ($model['before'] ?? []), (array) ($model['after'] ?? [])] as $values) {
            $side = [];
            foreach ($values as $column => $value) {
                if (in_array($column, $hidden, true) || ($model['op'] === 'created' && $column === $model['key_name'])) {
                    continue;
                }
                $side[(string) $column] = self::decode($value) ?? $value;
            }
            $sides[] = $side;
        }
        if (is_a((string) $model['class'], EntryTranslation::class, true) || $model['table'] === (new EntryTranslation)->getTable()) {
            $sides = array_map(self::entry(...), $sides);
            // Publishing copies the draft to the live columns: show those only when the draft didn't change.
            if ($sides[0] === [] && $sides[1] === []) {
                $sides = [self::liveOf((array) ($model['before'] ?? [])), self::liveOf((array) ($model['after'] ?? []))];
            }
        }

        return [$sides[0], $sides[1]];
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function entry(array $values): array
    {
        $out = [];
        foreach (['draft_title' => 'title', 'draft_slug' => 'slug', 'status' => 'status'] as $column => $field) {
            if (array_key_exists($column, $values)) {
                $out[$field] = $values[$column];
            }
        }
        foreach ((array) ($values['draft_data'] ?? []) as $field => $value) {
            $out[(string) $field] = $value;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private static function liveOf(array $values): array
    {
        $out = array_intersect_key($values, array_flip(['status', 'title', 'slug', 'published_at']));
        foreach ((array) (self::decode($values['data'] ?? null) ?? []) as $field => $value) {
            $out[(string) $field] = $value;
        }

        return $out;
    }

    /** @param  array<string, mixed>  $model */
    private static function label(array $model): string
    {
        $name = is_string($model['class'] ?? null) ? class_basename($model['class']) : Str::singular((string) preg_replace('/^sunrice_/', '', (string) $model['table']));

        return Str::ucfirst(Str::lower(Str::headline($name))).' #'.(is_scalar($model['key']) ? $model['key'] : '');
    }

    /** @return array<mixed>|null a JSON object or list as an array */
    private static function decode(mixed $value): ?array
    {
        if (is_array($value)) {
            return $value;
        }
        if (! is_string($value) || $value === '' || ! in_array($value[0], ['{', '['], true)) {
            return null;
        }
        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : null;
    }
}
