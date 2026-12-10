<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Laravel\Mcp\Server\Tool as McpServerTool;
use Throwable;

/**
 * The assistant's tools: every tool the Sunrice MCP server offers (built
 * from its registry at runtime, so a plugin's new tools appear on their
 * own), less those that delete and those in config('ai-assistant.tools.except'),
 * plus the assistant's own for what MCP lacks: the theme's template
 * overrides and stylesheets. Apps add their own with AiAssistant::tool().
 */
final class ToolRegistry
{
    /** @var array<string, class-string<AssistantTool>> the assistant's own tools */
    private array $own = [
        'list_templates' => Read\ListTemplates::class,
        'read_template' => Read\ReadTemplate::class,
        'read_stylesheet' => Read\ReadStylesheet::class,
        'write_template' => Write\WriteTemplate::class,
        'write_stylesheet' => Write\WriteStylesheet::class,
        'save_attachment' => Write\SaveAttachment::class,
    ];

    public function __construct(private readonly McpRegistry $mcp, private readonly ToolPolicy $policy) {}

    /** @param  class-string<AssistantTool>  $class */
    public function add(string $name, string $class): void
    {
        $this->own[$name] = $class;
    }

    /** @return array<string, class-string<AssistantTool>> the assistant's own tools */
    public function own(): array
    {
        return $this->own;
    }

    /**
     * Every tool, by name: the MCP server's it may get, then its own (an own tool doesn't replace an MCP one).
     *
     * @return array<string, AssistantTool>
     */
    public function all(): array
    {
        $tools = [];
        foreach ($this->mcp->classes() as $class) {
            try {
                $tool = app($class);
            } catch (Throwable $e) {
                report($e);

                continue;
            }
            if ($tool instanceof McpServerTool && $this->policy->offers($tool->name())) {
                $tools[$tool->name()] = new McpTool($tool, $this->policy);
            }
        }
        foreach ($this->own as $name => $class) {
            if (! isset($tools[$name]) && ! in_array($name, (array) config('ai-assistant.tools.except', []), true)) {
                $tools[$name] = app($class);
            }
        }

        return $tools;
    }

    /**
     * The tools this admin may use.
     *
     * @return list<AssistantTool>
     */
    public function for(Authorizable $user): array
    {
        return array_values(array_filter($this->all(), fn (AssistantTool $tool): bool => $tool->availableTo($user)));
    }
}
