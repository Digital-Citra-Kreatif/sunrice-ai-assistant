<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools\Read;

use Sunrice\Commerce\Mcp\Tools\GetOrderTool;

final class GetOrder extends BridgedReadTool
{
    public function name(): string
    {
        return 'get_order';
    }

    public function description(): string
    {
        return 'One order by id or number: items, totals, addresses, payment, shipments, refunds and its latest timeline.';
    }

    protected function sunriceTool(): string
    {
        return GetOrderTool::class;
    }
}
