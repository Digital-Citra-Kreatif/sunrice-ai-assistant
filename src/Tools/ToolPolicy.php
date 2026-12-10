<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools;

use Laravel\Mcp\Server\Tool as McpServerTool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use ReflectionClass;
use Sunrice\Admin\Ai\Tool as SunriceTool;
use Sunrice\AiAssistant\Guard\Redactor;
use Sunrice\Cms\Models\Entry;

/**
 * The assistant's rules for Sunrice's MCP tools: which it gets, which only
 * read, the area (and so the assistant permission) each changing tool is
 * in (config('ai-assistant.tools.areas')), and the no-delete rule: tools
 * that delete aren't offered, and a call that would delete or trash
 * something is refused.
 */
final class ToolPolicy
{
    /** Entry tools: their area is "products" for product entries, else "content". */
    public const ENTRY_TOOLS = ['cms_save_entry', 'cms_publish_entry', 'cms_unpublish_entry', 'cms_translate_entry', 'cms_manage_entry', 'cms_entry_revisions'];

    /** A tool whose name says it deletes. */
    private const DELETING_NAME = '/(^|_)(delete|deletes|trash|destroy|purge|remove|erase|wipe)(_|$)/';

    /** An argument value that asks to delete. */
    private const DELETING_VALUE = '/(^|[_\s-])(delete|trash|destroy|purge|remove|erase|wipe)([_\s-]|$)/i';

    /** Whether the assistant gets this MCP tool. */
    public function offers(string $name): bool
    {
        return preg_match(self::DELETING_NAME, $name) !== 1
            && ! in_array($name, (array) config('ai-assistant.tools.except', []), true);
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
            $entry = is_int($id) || (is_string($id) && ctype_digit($id)) ? Entry::query()->with('collection')->find((int) $id) : null;
            $collection = $entry !== null ? $entry->collection->handle : (is_string($arguments['collection'] ?? null) ? $arguments['collection'] : null);
            if ($collection !== null && in_array($collection, $collections, true)) {
                return 'products';
            }
        }

        return $this->area($name);
    }

    /**
     * Refuses a call that would delete or trash something.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @throws ToolRefusal
     */
    public function refuseDeleting(array $arguments): void
    {
        foreach ($arguments as $key => $value) {
            $deletes = (in_array(strtolower((string) $key), ['delete', 'destroy', 'trash', 'force_delete', 'purge'], true) && filter_var($value, FILTER_VALIDATE_BOOL))
                || (in_array(strtolower((string) $key), ['action', 'operation', 'mode', 'do'], true) && is_string($value) && preg_match(self::DELETING_VALUE, trim($value)) === 1);
            if ($deletes) {
                throw new ToolRefusal('The assistant can\'t delete or trash anything. Tell the admin they can do it themselves in the admin.');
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
