<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools\Read;

use Sunrice\Cms\Ai\GetEntry;

final class GetContent extends BridgedReadTool
{
    public function name(): string
    {
        return 'get_content';
    }

    public function description(): string
    {
        return 'An entry (page, post, product…) in a language: its fields and the draft\'s title, slug, data and SEO.';
    }

    protected function sunriceTool(): string
    {
        return GetEntry::class;
    }
}
