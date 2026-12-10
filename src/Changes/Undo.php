<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Changes;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Sunrice\Admin\Activity\ActivityLog;
use Sunrice\AiAssistant\Models\AssistantChange;
use Sunrice\AiAssistant\Permissions;
use Sunrice\AiAssistant\Templates\TemplateFiles;
use Sunrice\AiAssistant\Tools\ToolRefusal;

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
                'journal' => app(JournalUndo::class)->handle(Journal::fromArray($snapshot)),
                TemplateFiles::TEMPLATE, TemplateFiles::STYLESHEET => $this->file($change->kind, $snapshot),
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

    /** @param  array<string, mixed>  $snapshot */
    private function file(string $kind, array $snapshot): void
    {
        $files = app(TemplateFiles::class);
        $path = $files->check($kind, (string) $snapshot['path']);
        $files->put($path, is_string($snapshot['content'] ?? null) ? $snapshot['content'] : null);
    }
}
