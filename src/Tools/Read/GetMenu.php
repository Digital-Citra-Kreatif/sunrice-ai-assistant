<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools\Read;

use Sunrice\Cms\Ai\GetMenu as CmsGetMenu;

final class GetMenu extends BridgedReadTool
{
    public function name(): string
    {
        return 'get_menu';
    }

    public function description(): string
    {
        return 'Read a site menu (header, footer…): its items as a tree, with their targets and labels.';
    }

    protected function sunriceTool(): string
    {
        return CmsGetMenu::class;
    }
}
