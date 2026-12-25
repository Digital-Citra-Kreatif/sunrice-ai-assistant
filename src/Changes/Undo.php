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
use Sunrice\Cms\Models\EntryTranslation;
use Sunrice\Cms\Support\Access;
use Sunrice\Commerce\Mcp\Tools\UpdateStoreSettingsTool;

/**
 * Puts back what a change of the assistant's replaced: the admin who
 * undoes it needs the area's permission and the right to make the change
 * themselves (UndoPolicy), and only the admin who asked for it (or one
 * who may see the log) can. A change that was changed again since is
 * refused, so newer edits are never lost.
 */
final class Undo
{
    public function __construct(private readonly UndoPolicy $policy) {}

    /** Why this person can't undo the change, or null. A newer edit of what it changed is only found by handle(). */
    public function refusal(AssistantChange $change, Authenticatable&Authorizable $user): ?string
    {
        if ($change->reverted_at !== null) {
            return __('This change was already undone.');
        }
        if (! $change->visibleTo($user) || ! $user->can(Permissions::USE) || ! $user->can(Permissions::forArea($change->area))) {
            return __('You don\'t have permission to undo this change.');
        }
        if (($change->after['undoable'] ?? true) === false) {
            return __('This kind of change can\'t be undone from the chat.');
        }
        if ($change->kind !== 'journal') {
            $newer = AssistantChange::query()->where('subject', $change->subject)->where('kind', $change->kind)->whereKeyNot($change->id)
                ->where('id', '>', $change->id)->whereNull('reverted_at')->exists();

            return $newer ? __('The assistant changed this again later. Undo the newer change first.') : null;
        }
        $journal = Journal::fromArray($change->snapshotData() ?? []);
        if ($journal->isEmpty()) {
            return __('This kind of change can\'t be undone from the chat.');
        }
        if ($this->policy->deletesForGood($journal)) {
            return __('Undo would delete this for good, because it has no trash. Delete it in the admin instead.');
        }

        return $this->policy->allows($journal, $change->tool, $user) ? null : __('You don\'t have permission to undo this change.');
    }

    /** @return array<string, mixed> the change's card, with Undo only when this person can */
    public function card(AssistantChange $change, Authenticatable&Authorizable $user): array
    {
        $card = $change->card();

        return $change->reverted_at !== null ? $card : ['after' => [...(array) $card['after'], 'undoable' => $this->refusal($change, $user) === null]] + $card;
    }

    public function handle(AssistantChange $change, Authenticatable&Authorizable $user): void
    {
        $refusal = $this->refusal($change, $user);
        if ($refusal !== null) {
            throw new UndoFailed($refusal);
        }
        $snapshot = $change->snapshotData() ?? throw new UndoFailed(__('There\'s nothing kept to put back.'));

        try {
            match ($change->kind) {
                'journal' => app(JournalUndo::class)->handle(Journal::fromArray($snapshot), $change->id),
                'entry' => $this->entry($snapshot, $user),
                'menu' => $this->bridged(app(McpBridge::class)->call(CmsSaveMenu::class, ['handle' => $snapshot['handle'], 'items' => $snapshot['items']], asAssistant: false)),
                'settings' => $this->bridged(app(McpBridge::class)->call(UpdateStoreSettingsTool::class, ['section' => $snapshot['section'], 'values' => $snapshot['values']], asAssistant: false)),
                TemplateFiles::TEMPLATE, TemplateFiles::STYLESHEET => $this->file($change, $snapshot),
                default => throw new UndoFailed(__('This kind of change can\'t be undone.')),
            };
        } catch (ValidationException $e) {
            throw new UndoFailed(__('Couldn\'t undo: :reason', ['reason' => collect($e->errors())->flatten()->implode(' ')]));
        } catch (ToolRefusal $e) {
            throw new UndoFailed(__('Couldn\'t undo: :reason', ['reason' => $e->getMessage()]));
        }

        $change->forceFill(['reverted_at' => now(), 'reverted_by' => $user->getAuthIdentifier()])->save();
        app(ActivityLog::class)->record('undid AI change', $change->kind, $change->subject, $change->label, ['note' => 'AI assistant change #'.$change->id]);
    }

    /** @param  array<string, mixed>  $snapshot */
    private function entry(array $snapshot, Authorizable $user): void
    {
        $translation = EntryTranslation::query()->where('entry_id', $snapshot['entry_id'])->where('locale', $snapshot['locale'])->first()
            ?? throw new UndoFailed(__('The entry is gone.'));
        $entry = $translation->entry;
        if (! Access::entries($user, 'update', $entry->collection, $entry, $translation->locale)) {
            throw new UndoFailed(__('You don\'t have permission to edit this entry.'));
        }
        $live = $snapshot['live'];
        $isLive = $translation->isPublished();
        $mayPublish = Access::entries($user, 'publish', $entry->collection);
        if (is_array($live) && (! $isLive || $translation->title !== $live['title'] || $translation->slug !== $live['slug'] || ($translation->data ?? []) != $live['data'])) {
            $mayPublish || throw new UndoFailed(__('You don\'t have permission to publish this entry.'));
            $translation = app(SaveDraft::class)->handle($translation, ['title' => $live['title'], 'slug' => $live['slug'], 'data' => $live['data']]);
            $translation = app(PublishEntry::class)->handle($translation->fresh());
        } elseif ($live === null && $isLive) {
            $mayPublish || throw new UndoFailed(__('You don\'t have permission to unpublish this entry.'));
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
            throw new UndoFailed(__('Couldn\'t undo: :reason', ['reason' => $result->error]));
        }
    }
}
