<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Laravel\Mcp\Server\Tool as McpServerTool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use ReflectionClass;
use Sunrice\Admin\Ai\Tool as SunriceTool;
use Sunrice\Admin\Panel;
use Sunrice\AiAssistant\Guard\Redactor;
use Sunrice\AiAssistant\Support\AssistantContext;
use Sunrice\AiAssistant\Templates\SiteCode;
use Sunrice\Cms\Models\Entry;

/**
 * The assistant's rules for Sunrice's MCP tools: which it gets, which only
 * read, the area (and so the assistant permission) each changing tool is
 * in (config('ai-assistant.tools.areas')), and the never-delete rule:
 * the assistant only moves things to the trash (TRASH_TOOLS, after the
 * admin's Confirm), and any call that would delete for good, purge or
 * empty a trash is refused here, whatever the model was told.
 */
final class ToolPolicy
{
    /** Entry tools: their area is "products" for product entries, else "content". */
    public const ENTRY_TOOLS = ['cms_save_entry', 'cms_publish_entry', 'cms_unpublish_entry', 'cms_translate_entry', 'cms_manage_entry', 'cms_entry_revisions', 'cms_trash_entry'];

    /**
     * The only ways the assistant removes anything: into the trash, where
     * it can be restored. cms_trash_entry (an entry), manage_media with
     * action "trash" (media), delete_record on a resource with a trash.
     */
    public const TRASH_TOOLS = ['cms_trash_entry', 'manage_media', 'delete_record'];

    /** What the assistant says when it may not delete something. */
    public const NEVER_DELETE = 'The assistant never deletes anything permanently, so nothing was deleted. It can move things to the trash (where they can be restored) when the admin confirms; deleting for good, or what has no trash, is for a person in the admin.';

    /** A tool whose name says it deletes. */
    private const DELETING_NAME = '/(^|_)(delete|deletes|trash|destroy|purge|remove|erase|wipe|prune|empty)(_|$)/';

    /** An argument value that asks to delete, purge or empty something. */
    private const DELETING_VALUE = '/(^|[_\s-])(delete|deletes|trash|destroy|purge|remove|erase|wipe|prune|empty)([_\s-]|$)|forcedelete|force[_\s-]?delete/i';

    /** Argument names that ask to delete (when true). */
    private const DELETING_KEYS = ['delete', 'destroy', 'trash', 'force', 'force_delete', 'forcedelete', 'purge', 'permanent', 'permanently', 'empty_trash', 'wipe'];

    /** A tool or action name that takes something out of the trash. */
    private const RESTORING = '/(^|[_-])(restore|restores|untrash|undelete|recover)([_-]|$)/';

    /** A tool or action name that makes something public ("unpublish" doesn't match). */
    private const PUBLISHING = '/(^|[_-])(publish|publishes)([_-]|$)/';

    /** Argument names that pick what a tool does. */
    private const ACTION_KEYS = ['action', 'operation', 'mode', 'do'];

    /** Whether the assistant gets this MCP tool: none that delete, but the trash tools. */
    public function offers(string $name): bool
    {
        return (in_array($name, self::TRASH_TOOLS, true) || preg_match(self::DELETING_NAME, $name) !== 1)
            && ! in_array($name, (array) config('ai-assistant.tools.except', []), true);
    }

    /**
     * Whether this call moves something to the trash (an allowed one: it
     * runs only after the admin's Confirm on the card).
     *
     * @param  array<string, mixed>  $arguments
     */
    public function trashes(string $name, array $arguments): bool
    {
        return match ($name) {
            'cms_trash_entry' => ($arguments['restore'] ?? false) !== true,
            'manage_media' => ($arguments['action'] ?? null) === 'trash',
            'delete_record' => true,
            default => false,
        };
    }

    /**
     * Whether this call takes something out of the trash (or puts a backup
     * back): cms_trash_entry with restore, manage_media "restore",
     * code_backups "restore", a resource's restore action, or a tool named
     * for restoring. It runs only after the admin's Confirm on the card.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function restores(string $name, array $arguments): bool
    {
        $action = is_string($arguments['action'] ?? null) ? strtolower($arguments['action']) : '';

        return match ($name) {
            'cms_trash_entry' => ($arguments['restore'] ?? false) === true,
            'manage_media', 'code_backups' => $action === 'restore',
            'run_action' => preg_match(self::RESTORING, $action) === 1,
            default => preg_match(self::RESTORING, $name) === 1 || filter_var($arguments['restore'] ?? false, FILTER_VALIDATE_BOOL),
        };
    }

    /**
     * Whether this call makes something public: cms_publish_entry, a save
     * with publish: true (cms_save_entry, commerce_update_product…), a
     * resource's publish action, or a tool named for publishing. It runs
     * only after the admin's Confirm on the card. Unpublishing doesn't ask.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function publishes(string $name, array $arguments): bool
    {
        if ($name === 'run_action') {
            return is_string($arguments['action'] ?? null) && preg_match(self::PUBLISHING, strtolower($arguments['action'])) === 1;
        }

        return preg_match(self::PUBLISHING, $name) === 1 || filter_var($arguments['publish'] ?? false, FILTER_VALIDATE_BOOL);
    }

    /**
     * What the admin must confirm on a card before this call runs: "trash",
     * "restore", "publish", "code" (it puts code on the site that runs for
     * visitors), or null (it runs directly, as draft edits do).
     *
     * @param  array<string, mixed>  $arguments
     */
    public function asksFirst(string $name, array $arguments): ?string
    {
        return match (true) {
            $this->restores($name, $arguments) => 'restore',
            $this->trashes($name, $arguments) => 'trash',
            $this->publishes($name, $arguments) => 'publish',
            $this->siteCode($name, $arguments) !== null => 'code',
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return list<array{name: string, code: string, new: list<string>}>|null
     */
    public function siteCode(string $name, array $arguments): ?array
    {
        $user = app(AssistantContext::class)->user ?? auth()->user();

        return app(SiteCode::class)->of($name, $arguments, $user instanceof Authorizable ? $user : null);
    }

    public function readOnly(McpServerTool $tool): bool
    {
        if ($tool instanceof SunriceTool) {
            return $tool->isReadOnly();
        }

        return (new ReflectionClass($tool))->getAttributes(IsReadOnly::class) !== [];
    }

    /** The area of a changing tool, from config: an exact name first, then the longest prefix; "other" when none matches. */
    public function area(string $name): string
    {
        $areas = (array) config('ai-assistant.tools.areas', []);
        foreach ($areas as $area => $names) {
            if (in_array($name, (array) $names, true)) {
                return (string) $area;
            }
        }
        $best = null;
        $length = 0;
        foreach ($areas as $area => $names) {
            foreach ((array) $names as $pattern) {
                if (is_string($pattern) && str_ends_with($pattern, '*') && str_starts_with($name, $prefix = substr($pattern, 0, -1)) && strlen($prefix) > $length) {
                    [$best, $length] = [(string) $area, strlen($prefix)];
                }
            }
        }

        return $best ?? 'other';
    }

    /**
     * Every area a call of this tool can be in (entry tools: products or content).
     *
     * @return list<string>
     */
    public function possibleAreas(string $name): array
    {
        return in_array($name, self::ENTRY_TOOLS, true) ? array_values(array_unique(['products', $this->area($name)])) : [$this->area($name)];
    }

    /**
     * The area of this call: an entry tool on a product entry, or creating
     * one in a product collection, is "products".
     *
     * @param  array<string, mixed>  $arguments
     */
    public function areaFor(string $name, array $arguments): string
    {
        if (in_array($name, self::ENTRY_TOOLS, true)) {
            $collections = (array) config('commerce.catalog.collections', ['products']);
            $id = $arguments['id'] ?? null;
            $entry = is_int($id) || (is_string($id) && ctype_digit($id)) ? Entry::withTrashed()->with('collection')->find((int) $id) : null;
            $collection = $entry !== null ? $entry->collection->handle : (is_string($arguments['collection'] ?? null) ? $arguments['collection'] : null);
            if ($collection !== null && in_array($collection, $collections, true)) {
                return 'products';
            }
        }

        return $this->area($name);
    }

    /**
     * Refuses a call that would delete something for good: a deleting
     * tool other than the trash ones, force/purge/empty arguments, a
     * delete action, delete_record on a resource without a trash.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @throws ToolRefusal
     */
    public function refuseDeleting(string $name, array $arguments): void
    {
        if (! $this->offers($name) && preg_match(self::DELETING_NAME, $name) === 1) {
            throw new ToolRefusal(self::NEVER_DELETE);
        }
        $trash = $this->trashes($name, $arguments);
        foreach ($arguments as $key => $value) {
            $key = strtolower((string) $key);
            $deletes = (in_array($key, self::DELETING_KEYS, true) && filter_var($value, FILTER_VALIDATE_BOOL))
                || (in_array($key, self::ACTION_KEYS, true) && is_string($value) && preg_match(self::DELETING_VALUE, trim($value)) === 1
                    && ! ($trash && $key === 'action' && $value === 'trash'));
            if ($deletes) {
                throw new ToolRefusal(self::NEVER_DELETE);
            }
        }
        if ($name === 'delete_record') {
            $key = $arguments['resource'] ?? null;
            $resource = is_string($key) ? (app(Panel::class)->getResources()[$key] ?? null) : null;
            if ($resource === null || ! $resource->softDeletes()) {
                throw new ToolRefusal(self::NEVER_DELETE);
            }
        }
    }

    /**
     * Refuses a call that sets a key, password or token (payment keys,
     * webhook secrets, a user's password): the admin enters those themselves.
     *
     * @param  array<mixed>  $arguments
     *
     * @throws ToolRefusal
     */
    public function refuseSecrets(array $arguments): void
    {
        foreach ($arguments as $key => $value) {
            if (is_string($key) && Redactor::isSecretKey($key) && ! in_array($value, [null, '', []], true)) {
                throw new ToolRefusal('The assistant doesn\'t set keys, secrets, tokens or passwords. Tell the admin to enter it themselves in the admin.');
            }
            if (is_array($value)) {
                $this->refuseSecrets($value);
            }
        }
    }

    /** Whether a change made with this tool can't be undone from the chat. */
    public function irreversible(string $name): bool
    {
        return in_array($name, (array) config('ai-assistant.tools.irreversible', []), true);
    }
}
