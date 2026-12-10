<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools\Read;

use Sunrice\Cms\Ai\ListEntries;

final class ListContent extends BridgedReadTool
{
    public function name(): string
    {
        return 'list_content';
    }

    public function description(): string
    {
        return 'Without collection: the site\'s collections (pages, posts…). With one: its entries (id, title, slug, status, URL), searchable.';
    }

    protected function sunriceTool(): string
    {
        return ListEntries::class;
    }
}
