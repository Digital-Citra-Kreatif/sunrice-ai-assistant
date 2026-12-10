<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Changes;

use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Sunrice\Admin\Settings\SettingsStore;
use Throwable;

/**
 * What a tool call changed, kept so it can be undone: every model created,
 * updated or deleted while it ran (the values it had before and has
 * after), the panel's settings rows, and the files the call names. Logs,
 * the assistant's own records and conversations are left out.
 *
 * One listener (registered once) feeds it; it only keeps anything while
 * record() runs.
 */
final class ChangeJournal
{
    /** Models never kept: logs, the assistant's and laravel/ai's own records, notifications. */
    private const IGNORED = [
        'Sunrice\\Admin\\Activity\\',
        'Sunrice\\Admin\\Security\\',
        'Sunrice\\AiAssistant\\',
        'Laravel\\Ai\\',
        'Illuminate\\Notifications\\',
    ];

    /** @var array<string, array<string, mixed>>|null the models changed so far, while recording */
    private ?array $models = null;

    /** @var array<string, array{class: null, connection: string|null, table: string, key_name: string, key: mixed, row: array<string, mixed>}>|null rows as they were before an UPDATE or DELETE first touched them, while recording */
    private ?array $rows = null;

    private ?bool $settingsTable = null;

    /**
     * Runs the call and returns what it returned, with what it changed.
     *
     * @template T
     *
     * @param  Closure(): T  $run
     * @param  array<string, string>  $files  files the call may write: key => absolute path
     * @return array{0: T, 1: Journal}
     */
    public function record(Closure $run, array $files = []): array
    {
        $settings = $this->settings();
        $contents = array_map(fn (string $path): ?string => is_file($path) ? (string) file_get_contents($path) : null, $files);
        $this->hook();
        [$outer, $outerRows] = [$this->models, $this->rows];
        [$this->models, $this->rows] = [[], []];
        try {
            $result = $run();
        } finally {
            $models = $this->rows === [] ? $this->models : $this->writtenByQuery($this->models, $this->rows);
            [$this->models, $this->rows] = [$outer, $outerRows];
        }

        $now = $this->settings();
        $changedSettings = [];
        foreach (array_keys($now + $settings) as $key) {
            $before = $settings[$key] ?? null;
            $after = $now[$key] ?? null;
            if ($before !== $after) {
                $changedSettings[] = ['key' => (string) $key, 'before' => $before, 'after' => $after];
            }
        }
        $changedFiles = [];
        foreach ($files as $key => $path) {
            $after = is_file($path) ? (string) file_get_contents($path) : null;
            if ($after !== $contents[$key]) {
                $changedFiles[] = ['key' => (string) $key, 'path' => $path, 'before' => $contents[$key], 'after' => $after];
            }
        }

        return [$result, new Journal(array_values(array_filter($models, fn (array $m): bool => $m['op'] !== null)), $changedSettings, $changedFiles)];
    }

    /**
     * The model events, while recording.
     *
     * @param  array<int, mixed>  $payload
     */
    public function observe(string $event, array $payload): void
    {
        $model = $payload[0] ?? null;
        if ($this->models === null || ! $model instanceof Model || self::ignored($model)) {
            return;
        }
        $id = $model::class.'|'.$model->getConnectionName().'|'.json_encode($model->getKey());
        $entry = $this->models[$id] ?? ['class' => $model::class, 'connection' => $model->getConnectionName(), 'table' => $model->getTable(),
            'key_name' => $model->getKeyName(), 'key' => $model->getKey(), 'op' => null, 'before' => [], 'after' => []];

        if (str_starts_with($event, 'eloquent.created')) {
            $entry = ['op' => 'created', 'before' => null, 'after' => $model->getAttributes()] + $entry;
        } elseif (str_starts_with($event, 'eloquent.updated')) {
            foreach ($model->getChanges() as $column => $value) {
                if ($entry['op'] !== 'created' && ! array_key_exists($column, (array) $entry['before'])) {
                    $entry['before'][$column] = $model->getRawOriginal($column);
                }
                $entry['after'][$column] = $value;
            }
            $entry['op'] ??= 'updated';
        } elseif (str_starts_with($event, 'eloquent.deleted')) {
            if (in_array(SoftDeletes::class, class_uses_recursive($model), true) && method_exists($model, 'isForceDeleting') && ! $model->isForceDeleting()) {
                $column = method_exists($model, 'getDeletedAtColumn') ? (string) $model->getDeletedAtColumn() : 'deleted_at';
                if ($entry['op'] !== 'created' && ! array_key_exists($column, (array) $entry['before'])) {
                    $entry['before'][$column] = null;
                }
                $entry['after'][$column] = $model->getAttributes()[$column] ?? null;
                $entry['op'] ??= 'updated';
            } elseif ($entry['op'] === 'created') {
                unset($this->models[$id]);

                return;
            } else {
                $entry['before'] = [...$model->getRawOriginal(), ...(array) $entry['before']];
                $entry['after'] = null;
                $entry['op'] = 'deleted';
            }
        }
        $this->models[$id] = $entry;
    }

    public function recording(): bool
    {
        return $this->models !== null;
    }

    /** Tables never kept: logs, sessions, caches, queues, the assistant's and laravel/ai's own, settings (kept apart). */
    private const IGNORED_TABLES = '/^(sunrice_activity|sunrice_security|sunrice_settings|ai_assistant_|agent_conversation|cache|sessions|jobs|job_batches|failed_jobs|notifications|telescope_|pulse_|migrations)/';

    /** @var array<string, true> connections the query hook is on */
    private array $hooked = [];

    /**
     * Before an UPDATE or DELETE runs while recording, notes the rows it
     * will touch as they are: a write that skips model events (a query
     * update or bulk delete, as the CMS's draft save and menu save do) is
     * still seen and can be undone.
     */
    private function hook(): void
    {
        try {
            $connection = DB::connection();
        } catch (Throwable) {
            return;
        }
        if (isset($this->hooked[$connection->getName()])) {
            return;
        }
        $this->hooked[(string) $connection->getName()] = true;
        $connection->beforeExecuting(function (string $query, array $bindings, $connection): void {
            if ($this->rows !== null && ! $this->noting) {
                $this->noteRows($query, $bindings, $connection);
            }
        });
    }

    private bool $noting = false;

    /** @param  array<int|string, mixed>  $bindings */
    private function noteRows(string $query, array $bindings, Connection $connection): void
    {
        $sql = trim($query);
        if (preg_match('/^delete\s+from\s+([`"\[]?[\w.]+[`"\]]?)(\s+where\s+.+)?$/is', $sql, $m) === 1) {
            [$table, $where, $whereBindings] = [$m[1], $m[2] ?? '', array_values($bindings)];
        } elseif (preg_match('/^update\s+([`"\[]?[\w.]+[`"\]]?)\s+set\s+(.+?)(\s+where\s+.+)?$/is', $sql, $m) === 1) {
            [$table, $where] = [$m[1], $m[3] ?? ''];
            $whereBindings = array_slice(array_values($bindings), substr_count($m[2], '?'));
        } else {
            return;
        }
        $name = trim($table, '`"[]');
        if (preg_match(self::IGNORED_TABLES, (string) preg_replace('/^.*\./', '', $name)) === 1 || preg_match('/\b(join|order\s+by|limit)\b/i', $where) === 1) {
            return;
        }
        $this->noting = true;
        try {
            $rows = $connection->select('select * from '.$table.$where, $whereBindings);
        } catch (Throwable) {
            return;
        } finally {
            $this->noting = false;
        }
        foreach (array_slice($rows, 0, 500) as $row) {
            $row = (array) $row;
            if (! array_key_exists('id', $row)) {
                continue;
            }
            $id = $connection->getName().'|'.$name.'|'.json_encode($row['id']);
            $this->rows[$id] ??= ['class' => null, 'connection' => $connection->getName(), 'table' => $name, 'key_name' => 'id', 'key' => $row['id'], 'row' => $row];
        }
    }

    /** @return array<string, mixed>|null */
    private function row(?string $connection, string $table, string $keyName, mixed $key): ?array
    {
        try {
            $row = DB::connection($connection)->table($table)->where($keyName, $key)->first();
        } catch (Throwable) {
            return null;
        }

        return $row === null ? null : (array) $row;
    }

    /**
     * Adds what changed in the noted rows without a model event.
     *
     * @param  array<string, array<string, mixed>>  $models
     * @param  array<string, array{class: null, connection: string|null, table: string, key_name: string, key: mixed, row: array<string, mixed>}>  $rows
     * @return array<string, array<string, mixed>>
     */
    private function writtenByQuery(array $models, array $rows): array
    {
        $byRow = [];
        foreach ($models as $id => $entry) {
            $byRow[$entry['connection'].'|'.$entry['table'].'|'.json_encode($entry['key'])] = $id;
        }
        foreach ($rows as $rowId => $noted) {
            $id = $byRow[$rowId] ?? $rowId;
            $entry = $models[$id] ?? null;
            if (in_array($entry['op'] ?? null, ['created', 'deleted'], true)) {
                continue;
            }
            $now = $this->row($noted['connection'], $noted['table'], $noted['key_name'], $noted['key']);
            if ($now === null) {
                // Deleted without a model event: put back as the row was.
                $models[$id] = ['class' => $entry['class'] ?? null, 'connection' => $noted['connection'], 'table' => $noted['table'],
                    'key_name' => $noted['key_name'], 'key' => $noted['key'], 'op' => 'deleted', 'before' => $noted['row'], 'after' => null];

                continue;
            }
            $entry ??= ['class' => null, 'connection' => $noted['connection'], 'table' => $noted['table'],
                'key_name' => $noted['key_name'], 'key' => $noted['key'], 'op' => null, 'before' => [], 'after' => []];
            foreach ($now as $column => $value) {
                if (! array_key_exists($column, $noted['row']) || $noted['row'][$column] == $value) {
                    continue;
                }
                if (! array_key_exists($column, (array) $entry['before'])) {
                    $entry['before'][$column] = $noted['row'][$column];
                }
                $entry['after'][$column] = $value;
                $entry['op'] ??= 'updated';
            }
            $models[$id] = $entry;
        }

        return $models;
    }

    /** @return array<string, string|null> the panel's settings rows: section key => stored JSON */
    private function settings(): array
    {
        $this->settingsTable ??= rescue(fn () => Schema::hasTable(SettingsStore::TABLE), false, false);
        if (! $this->settingsTable) {
            return [];
        }
        try {
            /** @var array<string, string|null> $rows */
            $rows = DB::table(SettingsStore::TABLE)->pluck('values', 'key')->all();
        } catch (Throwable) {
            $rows = [];
        }

        return $rows;
    }

    private static function ignored(Model $model): bool
    {
        foreach ([...self::IGNORED, ...(array) config('ai-assistant.journal.ignore', [])] as $prefix) {
            if (is_string($prefix) && str_starts_with($model::class, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
