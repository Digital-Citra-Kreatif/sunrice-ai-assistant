<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools\Read;

use Sunrice\Commerce\Mcp\Tools\ListProductsTool;

final class LowStock extends BridgedReadTool
{
    public function name(): string
    {
        return 'low_stock';
    }

    public function description(): string
    {
        return 'Products running low on stock (tracked variants at or under their low-stock threshold).';
    }

    protected function sunriceTool(): string
    {
        return ListProductsTool::class;
    }

    protected function fixedArguments(): array
    {
        return ['stock' => 'low'];
    }
}
