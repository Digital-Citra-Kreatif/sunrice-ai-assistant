<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools;

use Laravel\Mcp\Server\Tool as McpServerTool;
use Sunrice\Admin\Ai\PanelServer;
use Sunrice\Admin\Panel;

/**
 * What the panel's MCP server offers external agents, read at runtime: its
 * own tools and every tool plugins and the app register (Panel::tools()),
 * and the server's instructions with theirs (Panel::aiInstructions()).
 * A tool a plugin adds shows up in the assistant without changes here.
 */
final class McpRegistry
{
    /** @return list<class-string<McpServerTool>> */
    public function classes(): array
    {
        return array_values(array_unique([...PanelServer::TOOLS, ...app(Panel::class)->getTools()]));
    }

    /** @return list<string> the server's instructions, then each plugin's */
    public function instructions(): array
    {
        return array_values(array_filter([PanelServer::INSTRUCTIONS, ...app(Panel::class)->getAiInstructions()], fn (string $text): bool => trim($text) !== ''));
    }
}
