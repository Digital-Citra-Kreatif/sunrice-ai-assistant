<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools\Write;

use Sunrice\Cms\Models\Entry;

final class UpdateContent extends EntryWriteTool
{
    public function name(): string
    {
        return 'update_content';
    }

    public function area(): string
    {
        return 'content';
    }

    public function description(): string
    {
        return 'Change a page, post or other entry (not products): title, slug, fields by handle (get_content shows them), SEO. Saved as a draft unless publish is true.';
    }

    protected function noun(): string
    {
        return 'Page';
    }

    protected function accepts(Entry $entry): bool
    {
        return ! in_array($entry->collection->handle, (array) config('commerce.catalog.collections', ['products']), true);
    }

    protected function wrongKind(): string
    {
        return 'That entry is a product; use update_product.';
    }
}
