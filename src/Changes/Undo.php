<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Changes;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Sunrice\Admin\Activity\ActivityLog;
use Sunrice\Admin\Ai\CodeBackupFailed;
use Sunrice\AiAssistant\Models\AssistantChange;
use Sunrice\AiAssistant\Permissions;
use Sunrice\AiAssistant\Templates\TemplateFiles;
use Sunrice\AiAssistant\Tools\BridgeResult;
use Sunrice\AiAssistant\Tools\McpBridge;
use Sunrice\AiAssistant\Tools\ToolRefusal;
use Sunrice\Cms\Actions\Entries\PublishEntry;
use Sunrice\Cms\Actions\Entries\SaveDraft;
use Sunrice\Cms\Actions\Entries\UnpublishEntry;
use Sunrice\Cms\Ai\SaveMenu as CmsSaveMenu;
use Sunrice\Cms\Models\Entry;
use Sunrice\Cms\Models\EntryTranslation;
use Sunrice\Cms\Models\Menu;
use Sunrice\Cms\Models\MenuItem;
use Sunrice\Cms\Support\Access;
use Sunrice\Commerce\Mcp\Tools\GetStoreSettingsTool;
use Sunrice\Commerce\Mcp\Tools\UpdateStoreSettingsTool;

/**
 * Puts back what a change of the assistant's replaced: the admin who
 * undoes it needs the area's permission, and only the admin who asked
 * for it (or one who may see the log) can. A change that was changed
 * again since is refused, so newer edits are never lost.
 */
final class Undo
{
    public function handle(AssistantChange $change, Authenticatable&Authorizable $user): void
    {
        if ($change->reverted_at !== null) {
            throw new UndoFailed('This change was already undone.');
        }
        if (! $user->can(Permissions::USE) || ! $user->can(Permissions::forArea($change->area))) {
            throw new UndoFailed('You don\'t have permission to undo this change.');
        }
        if ($change->user_id !== null && $change->user_id !== $user->getAuthIdentifier() && ! $user->can(Permissions::LOGS)) {
            throw new UndoFailed('Only the admin who asked for this change can undo it.');
        }
        if (($change->after['undoable'] ?? true) === false) {
            throw new UndoFailed('This kind of change can\'t be undone from the chat.');
        }
        $newer = $change->kind !== 'journal' && AssistantChange::query()->where('subject', $change->subject)->where('kind', $change->kind)->whereKeyNot($change->id)
            ->where('id', '>', $change->id)->whereNull('reverted_at')->exists();
        if ($newer) {
            throw new UndoFailed('The assistant changed this again later. Undo the newer change first.');
        }
        $snapshot = $change->snapshotData() ?? throw new UndoFailed('There\'s nothing kept to put back.');

        try {
            match ($change->kind) {
                'journal' => $this->journal(Journal::fromArray($snapshot), $user, $change),
                'entry' => $this->entry($snapshot, $user),
                'menu' => $this->bridged(app(McpBridge::class)->call(CmsSaveMenu::class, ['handle' => $snapshot['handle'], 'items' => $snapshot['items']], asAssistant: false)),
                'settings' => $this->bridged(app(McpBridge::class)->call(UpdateStoreSettingsTool::class, ['section' => $snapshot['section'], 'values' => $snapshot['values']], asAssistant: false)),
                TemplateFiles::TEMPLATE, TemplateFiles::STYLESHEET => $this->file($change, $snapshot),
                default => throw new UndoFailed('This kind of change can\'t be undone.'),
            };
        } catch (ValidationException $e) {
            throw new UndoFailed('Couldn\'t undo: '.collect($e->errors())->flatten()->implode(' '));
        } catch (ToolRefusal $e) {
            throw new UndoFailed('Couldn\'t undo: '.$e->getMessage());
        }

        $change->forceFill(['reverted_at' => now(), 'reverted_by' => $user->getAuthIdentifier()])->save();
        app(ActivityLog::class)->record('undid AI change', $change->kind, $change->subject, $change->label, ['note' => 'AI assistant change #'.$change->id]);
    }

    private function journal(Journal $journal, Authorizable $user, AssistantChange $change): void
    {
        $this->authorizeJournal($journal, $user);
        app(JournalUndo::class)->handle($journal, $change->id);
    }

    /** Recheck native CMS/Commerce/Admin permissions before applying a journal directly to models or settings. */
    private function authorizeJournal(Journal $journal, Authorizable $user): void
    {
        $liveFields = ['title', 'slug', 'data', 'status', 'published_at'];
        foreach ($journal->models as $model) {
            $class = (string) $model['class'];
            if ($class === Entry::class || $class === EntryTranslation::class) {
                $before = (array) ($model['before'] ?? []);
                $after = (array) ($model['after'] ?? []);
                $entryId = $class === Entry::class ? $model['key'] : ($after['entry_id'] ?? $before['entry_id'] ?? EntryTranslation::query()->whereKey($model['key'])->value('entry_id'));
                $entry = $entryId !== null ? Entry::withTrashed()->with('collection')->find($entryId) : null;
                if ($entry !== null) {
                    $locale = is_string($after['locale'] ?? $before['locale'] ?? null) ? (string) ($after['locale'] ?? $before['locale']) : null;
                    if (! Access::entries($user, 'update', $entry->collection, $entry, $locale)) {
                        throw new UndoFailed('You don\'t have permission to edit this entry.');
                    }
                    if ($class === EntryTranslation::class && array_intersect(array_keys($before + $after), $liveFields) !== [] && ! Access::entries($user, 'publish', $entry->collection)) {
                        throw new UndoFailed('You don\'t have permission to publish this entry.');
                    }
                }
            } elseif ($class === Menu::class || $class === MenuItem::class) {
                if (! $user->can('cms.menus.update')) {
                    throw new UndoFailed('You don\'t have permission to edit menus.');
                }
            }
        }

        foreach ($journal->settings as $setting) {
            if (str_starts_with($setting['key'], 'commerce.')) {
                $section = substr($setting['key'], strlen('commerce.'));
                if (! isset(GetStoreSettingsTool::sections()[$section])) {
                    throw new UndoFailed('You don\'t have permission to change these store settings.');
                }
            } elseif (! $user->can('sunrice.settings.update')) {
                throw new UndoFailed('You don\'t have permission to change these settings.');
            }
        }
    }

    /** @param  array<string, mixed>  $snapshot */
    private function entry(array $snapshot, Authorizable $user): void
    {
        $translation = EntryTranslation::query()->where('entry_id', $snapshot['entry_id'])->where('locale', $snapshot['locale'])->first()
            ?? throw new UndoFailed('The entry is gone.');
        $entry = $translation->entry;
        if (! Access::entries($user, 'update', $entry->collection, $entry, $translation->locale)) {
            throw new UndoFailed('You don\'t have permission to edit this entry.');
        }
        $live = $snapshot['live'];
        $isLive = $translation->isPublished();
        $mayPublish = Access::entries($user, 'publish', $entry->collection);
        if (is_array($live) && (! $isLive || $translation->title !== $live['title'] || $translation->slug !== $live['slug'] || ($translation->data ?? []) != $live['data'])) {
            $mayPublish || throw new UndoFailed('You don\'t have permission to publish this entry.');
            $translation = app(SaveDraft::class)->handle($translation, ['title' => $live['title'], 'slug' => $live['slug'], 'data' => $live['data']]);
            $translation = app(PublishEntry::class)->handle($translation->fresh());
        } elseif ($live === null && $isLive) {
            $mayPublish || throw new UndoFailed('You don\'t have permission to unpublish this entry.');
            $translation = app(UnpublishEntry::class)->handle($translation);
        }
        $draft = $snapshot['draft'];
        app(SaveDraft::class)->handle($translation->fresh(), ['title' => $draft['title'], 'slug' => $draft['slug'], 'data' => $draft['data']]);
    }

    /**
     * Puts the file back; the version it replaces (or removes, when the
     * assistant had created it) is backed up first.
     *
     * @param  array<string, mixed>  $snapshot
     */
    private function file(AssistantChange $change, array $snapshot): void
    {
        $files = app(TemplateFiles::class);
        $path = $files->check($change->kind, (string) $snapshot['path']);
        $content = is_string($snapshot['content'] ?? null) ? $snapshot['content'] : null;
        $now = $files->read($path);
        if ($now !== null || $content !== null) {
            try {
                app(CodeBackup::class)->before('undo', $path, $now, $content, ['change_id' => $change->id]);
            } catch (CodeBackupFailed $e) {
                throw new UndoFailed($e->getMessage());
            }
        }
        $files->put($path, $content);
    }

    private function bridged(BridgeResult $result): void
    {
        if (! $result->ok) {
            throw new UndoFailed('Couldn\'t undo: '.$result->error);
        }
    }
}
