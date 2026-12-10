<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools\Read;

use Sunrice\Commerce\Mcp\Tools\ListOrdersTool;

final class FindOrders extends BridgedReadTool
{
    public function name(): string
    {
        return 'find_orders';
    }

    public function description(): string
    {
        return 'Find orders, newest first: by status, payment_status, fulfillment_status, from/to (Y-m-d), or search (order number, customer name, email, phone, SKU).';
    }

    protected function sunriceTool(): string
    {
        return ListOrdersTool::class;
    }
}
