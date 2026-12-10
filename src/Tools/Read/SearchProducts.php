<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools\Read;

use Sunrice\Commerce\Mcp\Tools\ListProductsTool;

final class SearchProducts extends BridgedReadTool
{
    public function name(): string
    {
        return 'search_products';
    }

    public function description(): string
    {
        return 'Search products by title or SKU, or filter by stock (in, out, low) or featured: entry id, title, price, stock, status.';
    }

    protected function sunriceTool(): string
    {
        return ListProductsTool::class;
    }
}
