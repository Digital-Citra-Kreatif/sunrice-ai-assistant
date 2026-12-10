<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools\Read;

use Sunrice\Commerce\Mcp\Tools\GetStoreInfoTool;

final class StoreOverview extends BridgedReadTool
{
    public function name(): string
    {
        return 'store_overview';
    }

    public function description(): string
    {
        return 'Start here: the store\'s name, currency (with an example amount), selling mode, whether orders are paused, which modules are on, and the to-dos.';
    }

    protected function sunriceTool(): string
    {
        return GetStoreInfoTool::class;
    }
}
