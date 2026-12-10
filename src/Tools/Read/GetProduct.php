<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools\Read;

use Sunrice\Commerce\Mcp\Tools\GetProductTool;

final class GetProduct extends BridgedReadTool
{
    public function name(): string
    {
        return 'get_product';
    }

    public function description(): string
    {
        return 'One product by entry id or SKU: its Product data field (variants, prices, SKUs, options), live stock and prices, and notes on how to edit it with update_product.';
    }

    protected function sunriceTool(): string
    {
        return GetProductTool::class;
    }
}
