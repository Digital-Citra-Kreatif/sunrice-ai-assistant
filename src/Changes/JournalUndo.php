<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Changes;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Sunrice\Admin\Ai\CodeBackupFailed;
use Sunrice\Admin\Ai\CodeBackups;
use Sunrice\Admin\Events\SettingsSaved;
use Sunrice\Admin\Panel;
use Sunrice\Admin\Resources\Forms\Code;
use Sunrice\Admin\Settings\SettingsStore;
use Sunrice\AiAssistant\Support\AssistantContext;
use Sunrice\AiAssistant\Tools\McpBridge;
use Sunrice\Cms\Ai\WriteTemplate;

/**
 * Puts back what a tool call changed (a Journal): each model's values as
 * they were, records it created moved to the trash with all that belongs
 * to them (one without a trash is refused: UndoPolicy), ones it deleted made again,
 * settings rows and files as they were (a file's current version backed
 * up first). Through the models, so their
 * events (caches, search, the site's page cache) follow. Refused when
 * any of it changed again since, so a later edit is never lost.
 */
final class JournalUndo
{
    public function __construct(private readonly UndoPolicy $policy) {}

    /** @throws UndoFailed */
    public function handle(Journal $journal, ?int $changeId = null): void
    {
        $this->checkUnchanged($journal);
        $this->backUpCodeSettings($journal, $changeId);
        // Files other than the CMS's (whose own tool backs them up): backed up before anything changes.
        foreach ($journal->files as $file) {
            if (! str_starts_with($file['key'], 'cms:') && ($file['after'] !== null || $file['before'] !== null)) {
                try {
                    app(CodeBackup::class)->before('undo', CodeBackups::relative($file['path']), $file['after'], $file['before'], ['change_id' => $changeId]);
                } catch (CodeBackupFailed $e) {
                    throw new UndoFailed($e->getMessage());
                }
            }
        }

        DB::transaction(function () use ($journal): void {
            foreach (array_reverse($journal->models) as $model) {
                if ($model['op'] === 'created' && $this->policy->stays($journal, $model)) {
                    continue;
                }
                $this->restoreModel($model);
            }
        });
        foreach ($journal->settings as $setting) {
            $this->restoreSetting($setting);
        }
        foreach ($journal->files as $file) {
            $this->restoreFile($file);
        }
    }

    /**
     * Code settings (a section's Code fields: head/body scripts, custom
     * CSS) that undo puts back: their current values are backed up first
     * with CodeBackups (settings/{section}/{key}.{ext}), as update_settings does.
     *
     * @throws UndoFailed
     */
    private function backUpCodeSettings(Journal $journal, ?int $changeId): void
    {
        $files = [];
        foreach ($journal->settings as $setting) {
            $now = (array) json_decode((string) $setting['after'], true);
            $then = (array) json_decode((string) $setting['before'], true);
            foreach (app(Panel::class)->settingsForAgents() as $section) {
                if ($section->class::key() !== $setting['key']) {
                    continue;
                }
                foreach ($section->fields() as $field) {
                    $value = $now[$field->name] ?? null;
                    if ($field instanceof Code && is_string($value) && $value !== ($then[$field->name] ?? null)) {
                        $files[] = ['path' => CodeBackups::settingPath($section->key(), $field->name, $field->getLanguage()), 'action' => 'changed', 'before' => $value];
                    }
                }
            }
        }
        if ($files === []) {
            return;
        }
        try {
            $user = app(AssistantContext::class)->user ?? auth()->user();
            app(CodeBackups::class)->backup('undo', $files, [
                ...($user instanceof Model ? ['user' => ['id' => $user->getKey(), 'email' => $user->getAttribute('email')]] : []),
                'via' => 'AI assistant', 'change_id' => $changeId,
            ]);
        } catch (CodeBackupFailed $e) {
            throw new UndoFailed($e->getMessage());
        }
    }

    /** @throws UndoFailed */
    private function checkUnchanged(Journal $journal): void
    {
        foreach ($journal->models as $model) {
            $row = DB::connection($model['connection'])->table((string) $model['table'])->where((string) $model['key_name'], $model['key'])->first();
            $row = $row === null ? null : (array) $row;
            if ($model['op'] === 'deleted' && $row !== null) {
                throw new UndoFailed(__('Something it deleted is back already.'));
            }
            if ($model['op'] === 'created' && $row !== null) {
                foreach ((array) $model['after'] as $column => $value) {
                    if (array_key_exists($column, $row) && ! self::same($row[$column], $value)) {
                        throw new UndoFailed(__('It was changed again after this (“:field”). Undo the newer change first, or change it by hand.', ['field' => $column]));
                    }
                }
            }
            if ($model['op'] === 'updated') {
                if ($row === null) {
                    throw new UndoFailed(__('What it changed is gone.'));
                }
                foreach ((array) $model['after'] as $column => $value) {
                    if (array_key_exists($column, $row) && ! self::same($row[$column], $value)) {
                        throw new UndoFailed(__('It was changed again after this (“:field”). Undo the newer change first, or change it by hand.', ['field' => $column]));
                    }
                }
            }
        }
        $rows = $journal->settings === [] ? [] : DB::table(SettingsStore::TABLE)->pluck('values', 'key')->all();
        foreach ($journal->settings as $setting) {
            if (! self::same($rows[$setting['key']] ?? null, $setting['after'])) {
                throw new UndoFailed(__('The settings were changed again after this. Undo the newer change first.'));
            }
        }
        foreach ($journal->files as $file) {
            $now = is_file($file['path']) ? (string) file_get_contents($file['path']) : null;
            if ($now !== $file['after']) {
                throw new UndoFailed(__('The file was changed again after this. Undo the newer change first.'));
            }
        }
    }

    /** @param  array<string, mixed>  $entry */
    private function restoreModel(array $entry): void
    {
        $class = (string) $entry['class'];
        if (! is_a($class, Model::class, true)) {
            $this->restoreRow($entry);

            return;
        }
        /** @var Model $prototype */
        $prototype = new $class;
        $prototype->setConnection($entry['connection']);
        $query = $prototype->newQueryWithoutScopes()->where((string) $entry['key_name'], $entry['key']);

        if ($entry['op'] === 'created') {
            $model = $query->first();
            if ($model !== null) {
                // A record goes to the trash; only a part of one that was there (a menu's link) is taken away.
                $model->delete();
            }

            return;
        }
        if ($entry['op'] === 'deleted') {
            $model = $prototype->newInstance([], false);
            $model->setConnection($entry['connection']);
            $model->setRawAttributes((array) $entry['before']);
            $model->save();

            return;
        }
        $model = $query->first() ?? throw new UndoFailed(__('What it changed is gone.'));
        $model->setRawAttributes([...$model->getAttributes(), ...(array) $entry['before']]);
        $model->save();
    }

    /**
     * A row written without a model (a query update or bulk delete): put back as it was.
     *
     * @param  array<string, mixed>  $entry
     */
    private function restoreRow(array $entry): void
    {
        $table = DB::connection($entry['connection'])->table((string) $entry['table']);
        if ($entry['op'] === 'deleted') {
            $table->insert((array) $entry['before']);
        } elseif ($entry['op'] === 'updated') {
            $table->where((string) $entry['key_name'], $entry['key'])->update((array) $entry['before']);
        } elseif ($entry['op'] === 'created') {
            $table->where((string) $entry['key_name'], $entry['key'])->delete();
        }
    }

    /** @param  array{key: string, before: string|null, after: string|null}  $setting */
    private function restoreSetting(array $setting): void
    {
        if ($setting['before'] === null) {
            DB::table(SettingsStore::TABLE)->where('key', $setting['key'])->delete();
        } else {
            DB::table(SettingsStore::TABLE)->updateOrInsert(['key' => $setting['key']], ['values' => $setting['before'], 'updated_at' => now()]);
        }
        app(SettingsStore::class)->forget();
        $before = (array) json_decode((string) $setting['before'], true);
        $after = (array) json_decode((string) $setting['after'], true);
        $changed = array_filter(array_keys($before + $after), fn (int|string $key): bool => ($before[$key] ?? null) !== ($after[$key] ?? null));
        SettingsSaved::dispatch($setting['key'], array_values(array_map('strval', $changed)));
    }

    /** @param  array{key: string, path: string, before: string|null, after: string|null}  $file */
    private function restoreFile(array $file): void
    {
        // A CMS template goes back through the CMS's own tool (its checks, backup, log and the site's page cache).
        if (str_starts_with($file['key'], 'cms:')) {
            $result = app(McpBridge::class)->call(WriteTemplate::class, $file['before'] === null
                ? ['path' => substr($file['key'], 4), 'delete' => true]
                : ['path' => substr($file['key'], 4), 'content' => $file['before']], asAssistant: false);
            if (! $result->ok) {
                throw new UndoFailed(__('Couldn\'t undo: :reason', ['reason' => $result->error]));
            }

            return;
        }
        $file['before'] === null ? File::delete($file['path']) : File::put($file['path'], $file['before']);
    }

    /** Stored values compared as the database gives them back (numbers as text, JSON by its value). */
    private static function same(mixed $stored, mixed $kept): bool
    {
        if ($stored === null || $kept === null) {
            return $stored === $kept;
        }
        if (is_string($stored) && is_string($kept) && $stored !== '' && in_array($stored[0], ['{', '['], true)) {
            return json_decode($stored, true) == json_decode($kept, true);
        }

        return (string) (is_bool($stored) ? (int) $stored : $stored) === (string) (is_bool($kept) ? (int) $kept : $kept);
    }
}
