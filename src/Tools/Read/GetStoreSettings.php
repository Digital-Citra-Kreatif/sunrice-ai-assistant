<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools\Read;

use Sunrice\Commerce\Mcp\Tools\GetStoreSettingsTool;

final class GetStoreSettings extends BridgedReadTool
{
    public function name(): string
    {
        return 'get_store_settings';
    }

    public function description(): string
    {
        return 'Without section: the store settings sections the admin may change. With one: its fields and current values (passwords are never shown).';
    }

    protected function sunriceTool(): string
    {
        return GetStoreSettingsTool::class;
    }
}
