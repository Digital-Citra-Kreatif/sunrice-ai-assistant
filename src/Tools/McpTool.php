<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;
use Laravel\Mcp\Server\Tool as McpServerTool;
use Sunrice\Admin\Activity\Activity;
use Sunrice\AiAssistant\Changes\ChangeJournal;
use Sunrice\AiAssistant\Changes\ChangeRecorder;
use Sunrice\AiAssistant\Changes\Undo;
use Sunrice\AiAssistant\Changes\UndoPolicy;
use Sunrice\AiAssistant\Permissions;
use Sunrice\AiAssistant\Support\AssistantContext;
use Sunrice\Commerce\Mcp\CommerceTool;
use Throwable;

/**
 * One of Sunrice's MCP tools, as the assistant uses it: the same name,
 * description and parameters external agents get, run as the admin
 * through McpBridge, with the assistant's layer on top: its area
 * permission, the no-delete rule, the admin's own Confirm for tools that
 * need confirm: true, and a change card with Undo for whatever it changed.
 */
final class McpTool extends AssistantTool
{
    private const FAILED_NOTE = 'Their Confirm is used up and nothing runs again by itself. Tell the admin that it failed and what the state is now. If they ask for it again, call this tool again: they get a new card.';

    public function __construct(private readonly McpServerTool $tool, private readonly ToolPolicy $policy) {}

    public function name(): string
    {
        return $this->tool->name();
    }

    public function description(): string
    {
        return self::compact((string) $this->tool->description(), 140);
    }

    protected function maxOutputChars(): ?int
    {
        return $this->name() === 'cms_read_template' ? null : parent::maxOutputChars();
    }

    protected function parameters(JsonSchema $schema): array
    {
        return $this->tool->schema($schema);
    }

    public function readOnly(): bool
    {
        return $this->policy->readOnly($this->tool);
    }

    public function area(): ?string
    {
        return $this->readOnly() ? null : $this->policy->area($this->name());
    }

    public function areaFor(Request $request): ?string
    {
        return $this->readOnly() ? null : $this->policy->areaFor($this->name(), $request->all());
    }

    /** The admin may use it: the assistant's permission (and an area's, for changing tools), and the tool's own checks. */
    public function availableTo(Authorizable $user): bool
    {
        if (! $user->can(Permissions::USE)) {
            return false;
        }
        if (! $this->readOnly() && ! collect($this->policy->possibleAreas($this->name()))->contains(fn (string $area): bool => $user->can(Permissions::forArea($area)))) {
            return false;
        }

        return ! method_exists($this->tool, 'shouldRegister') || (bool) $this->tool->shouldRegister();
    }

    /**
     * Whether availableTo() is all it asks before it changes something: a
     * Commerce tool names the one permission it needs. One that names only
     * the right to look asks for more per change.
     */
    public function checksItself(): bool
    {
        $permission = $this->tool instanceof CommerceTool ? (fn (): ?string => $this->permission)->call($this->tool) : null;

        return $permission !== null && ! str_ends_with($permission, '.view');
    }

    protected function run(Request $request): mixed
    {
        $arguments = $request->all();
        $this->policy->refuseDeleting($this->name(), $arguments);
        $bridge = app(McpBridge::class);
        $asks = $this->policy->asksFirst($this->name(), $arguments);
        if ($this->readOnly() && $asks === null) {
            return $this->bridged($bridge->call($this->tool::class, $arguments));
        }

        $this->policy->refuseSecrets($arguments);
        $user = app(AssistantContext::class)->user ?? auth()->user();
        $gate = app(ConfirmationGate::class);
        $approved = null;
        if ($asks === 'restore' || $asks === 'publish') {
            // Out of the trash, or public, only after the admin's own Confirm on the card for exactly this call.
            unset($arguments['confirm']);
            if (! $user instanceof Authenticatable) {
                throw new ToolRefusal('This needs the admin\'s Confirm in the chat; nothing was changed.');
            }
            $approved = $gate->consume($user, $this->name(), $arguments);
            if ($approved === null) {
                $this->repeatConfirmed($gate, $user, $arguments);
                $title = $this->confirmTitle($arguments);

                return $this->askToConfirm($gate->request($user, $this->name(), $arguments, $title, $title), $arguments);
            }
            // What runs is the call the admin confirmed; a tool's own "ask first" (publishing over editor changes) is answered too.
            $arguments = [...$approved['arguments'], 'confirm' => true];
        } elseif ($asks === 'trash') {
            // Into the trash only after the admin's own Confirm on the card for exactly this call.
            unset($arguments['confirm']);
            // "restore": false is the same call as no restore (only true restores): models add it on the confirmed call.
            if (($arguments['restore'] ?? null) === false) {
                unset($arguments['restore']);
            }
            if (! $user instanceof Authenticatable) {
                throw new ToolRefusal(ToolPolicy::NEVER_DELETE);
            }
            // The admin's Confirm on the card for exactly this call is what counts, whether or not the model also sent confirm: true.
            $approved = $gate->consume($user, $this->name(), $arguments);
            if ($approved === null) {
                $this->repeatConfirmed($gate, $user, $arguments);

                return $this->askToConfirm($gate->request($user, $this->name(), $arguments, $this->trashWhat($arguments), $this->confirmTitle($arguments)), $arguments);
            }
            $arguments = $approved['arguments'];
        } elseif ($user instanceof Authenticatable) {
            // Only the admin confirms, on the card: a call matching a card they confirmed runs (confirm: true),
            // any other confirm: true from the model is dropped, and the tool asks again.
            $approved = $gate->consume($user, $this->name(), $arguments);
            if ($approved !== null) {
                $arguments = [...$approved['arguments'], 'confirm' => true];
            } elseif (array_key_exists('confirm', $arguments) && filter_var($arguments['confirm'], FILTER_VALIDATE_BOOL)) {
                $arguments['confirm'] = false;
            }
        } elseif (array_key_exists('confirm', $arguments)) {
            $arguments['confirm'] = false;
        }

        $since = (int) Activity::query()->max('id');
        try {
            [$result, $journal] = app(ChangeJournal::class)->record(fn () => $bridge->call($this->tool::class, $arguments), $this->files($arguments));
        } catch (Throwable $e) {
            if ($approved === null || ! $user instanceof Authenticatable) {
                throw $e;
            }
            $gate->failed($user, $approved['card']);
            report($e);
            throw new ToolRefusal('The confirmed call failed; don\'t guess at the reason. '.self::FAILED_NOTE);
        }
        $failed = $approved !== null && ! $result->ok;
        if ($failed && $user instanceof Authenticatable) {
            $gate->failed($user, $approved['card']);
        }

        if (! $result->ok && $journal->isEmpty()) {
            if ($user instanceof Authenticatable && ConfirmationGate::asksToConfirm($result->error)) {
                return $this->askToConfirm($gate->request($user, $this->name(), $arguments, (string) $result->error, $this->confirmTitle($arguments, $result->error)), $arguments);
            }
            throw new ToolRefusal($failed ? 'The confirmed call failed: '.$result->error.' '.self::FAILED_NOTE : (string) $result->error);
        }
        if ($journal->isEmpty()) {
            return ['result' => $result->data, 'changed' => false];
        }

        $labels = Activity::query()->where('id', '>', $since)->whereNotNull('subject_label')->orderBy('id')->limit(5)->pluck('subject_label')->unique()->take(3)->implode(', ');
        $data = $result->data;
        $named = is_array($data) ? ($data['title'] ?? $data['name'] ?? $data['label'] ?? null) : null;
        $labels = $labels !== '' ? $labels : (is_string($named) ? Str::limit($named, 80) : '');
        $label = app(ConfirmLabel::class)->done($this->name(), $arguments, $this->policy->asksFirst($this->name(), $arguments), app(AssistantContext::class)->language, $labels);
        $undoable = ! $this->policy->irreversible($this->name()) && ! app(UndoPolicy::class)->deletesForGood($journal);
        $url = is_array($data) && is_string($data['url'] ?? null) ? $data['url'] : null;
        // A CMS entry saved as a draft isn't on the site yet.
        $live = is_array($data) && is_bool($data['has_unpublished_changes'] ?? null) ? ! $data['has_unpublished_changes'] && ($data['status'] ?? null) === 'published' : null;
        // Sunrice backs up templates and code settings itself (CodeBackups): the card names the folder.
        $backup = is_array($data) && is_string($data['backup'] ?? null) ? $data['backup'] : null;
        $change = app(ChangeRecorder::class)->journal((string) $this->areaFor($request), $this->name(), $label, $journal, $url, $undoable, $live, $backup);
        $card = $user instanceof Authenticatable ? app(Undo::class)->card($change, $user) : $change->card();
        $undoable = $card['after']['undoable'];

        return [
            ...($result->ok ? ['result' => $data] : ['error' => $result->error]),
            'changed' => true,
            'change_id' => $change->id,
            'change' => $card,
            'note' => $failed ? 'It failed after making this change. '.self::FAILED_NOTE : ($this->policy->trashes($this->name(), $arguments)
                ? 'Moved to the trash, not deleted: tell the admin it can be restored (Undo on the change card, or from the trash).'
                : ($undoable ? 'Done. The admin sees this change with an Undo button.' : 'Done. The admin sees this change; it can\'t be undone from the chat.')),
        ];
    }

    /**
     * The admin confirmed this tool with other arguments: the model is told
     * that exact call (once) instead of the admin getting a second card.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @throws ToolRefusal
     */
    private function repeatConfirmed(ConfirmationGate $gate, Authenticatable $user, array $arguments): void
    {
        $confirmed = $gate->confirmedOther($user, $this->name(), $arguments);
        if ($confirmed !== null) {
            throw new ToolRefusal('Not done: the admin confirmed a different call. Call '.$this->name().' again with exactly these arguments, nothing added or changed: '
                .json_encode([...$confirmed, 'confirm' => true], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
    }

    /**
     * @param  array{id: string, tool: string, what: string, title?: string, status: string}  $card
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function askToConfirm(array $card, array $arguments): array
    {
        unset($arguments['confirm']);

        return [
            'needs_confirmation' => true,
            // The card is for exactly these arguments: one added after Confirm (even a default) makes it another call.
            'call_after_confirm' => [...$arguments, 'confirm' => true],
            'note' => 'Nothing done yet. The admin already sees a Confirm/Cancel card for this call: don\'t ask again or explain; reply with nothing (or one short line, no question) and stop. After their Confirm message, call this tool again with exactly call_after_confirm.',
            'confirmation' => $card,
        ];
    }

    /** @param  array<string, mixed>  $arguments */
    private function confirmTitle(array $arguments, ?string $error = null): string
    {
        return app(ConfirmLabel::class)->for($this->name(), $arguments, $error, app(AssistantContext::class)->language, $this->policy->asksFirst($this->name(), $arguments));
    }

    /**
     * What the confirm card says for a call into the trash.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function trashWhat(array $arguments): string
    {
        $id = is_scalar($arguments['id'] ?? null) ? (string) $arguments['id'] : '?';
        $what = match ($this->name()) {
            'cms_trash_entry' => "entry #{$id}",
            'manage_media' => "media file #{$id}",
            default => (is_string($arguments['resource'] ?? null) ? $arguments['resource'] : 'record')." #{$id}",
        };

        return "Move {$what} to the trash? It is not deleted permanently: it can be restored from the trash, or with Undo on the change card.";
    }

    /**
     * Files the call may write, kept for undo: a CMS template's.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, string>
     */
    private function files(array $arguments): array
    {
        $path = $arguments['path'] ?? null;
        if ($this->name() !== 'cms_write_template' || ! is_string($path) || preg_match('#^[A-Za-z0-9_\-/]+\.blade\.php$#', ltrim($path, '/')) !== 1 || str_contains($path, '..')) {
            return [];
        }

        return ['cms:'.ltrim($path, '/') => resource_path('views/cms/'.ltrim($path, '/'))];
    }
}
