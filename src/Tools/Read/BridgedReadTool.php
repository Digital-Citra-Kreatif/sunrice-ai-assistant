<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools\Read;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Laravel\Mcp\Server\Tool as McpTool;
use Sunrice\AiAssistant\Tools\AssistantTool;
use Sunrice\AiAssistant\Tools\McpBridge;

/** A reading tool answered by one of Sunrice's own tools, with its arguments. */
abstract class BridgedReadTool extends AssistantTool
{
    /** @return class-string<McpTool> */
    abstract protected function sunriceTool(): string;

    /** @return array<string, mixed> arguments always sent */
    protected function fixedArguments(): array
    {
        return [];
    }

    protected function parameters(JsonSchema $schema): array
    {
        /** @var McpTool $tool */
        $tool = app($this->sunriceTool());

        return array_diff_key($tool->schema($schema), $this->fixedArguments());
    }

    protected function run(Request $request): mixed
    {
        return $this->bridged(app(McpBridge::class)->call($this->sunriceTool(), [...$request->all(), ...$this->fixedArguments()]));
    }
}
