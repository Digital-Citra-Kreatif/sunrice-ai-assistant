<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools\Read;

use Sunrice\Commerce\Mcp\Tools\SalesReportTool;

final class SalesSummary extends BridgedReadTool
{
    public function name(): string
    {
        return 'sales_summary';
    }

    public function description(): string
    {
        return 'Sales and other store reports, as in Shop → Reports: report (sales by default; products, categories, brands, vouchers, customers, stock, searches), period (today, 7d, 30d, 90d, month, last_month, year) or from/to (Y-m-d), compare (previous, year, none), interval. Money is integers in the smallest currency unit.';
    }

    protected function sunriceTool(): string
    {
        return SalesReportTool::class;
    }
}
