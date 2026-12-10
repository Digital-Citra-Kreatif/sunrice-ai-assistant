<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools\Write;

use Sunrice\Cms\Models\Entry;

final class UpdateProduct extends EntryWriteTool
{
    public function name(): string
    {
        return 'update_product';
    }

    public function area(): string
    {
        return 'products';
    }

    public function description(): string
    {
        return 'Change a product: its title, slug, description and other fields, SEO, and its Product data field (variants, prices, SKUs, options: get_product shows the current value and how to edit it; send the whole product object back, keeping variant ids). Prices are integers in the smallest currency unit. Saved as a draft unless publish is true. Stock is not changed here.';
    }

    protected function noun(): string
    {
        return 'Product';
    }

    protected function accepts(Entry $entry): bool
    {
        return in_array($entry->collection->handle, (array) config('commerce.catalog.collections', ['products']), true);
    }

    protected function wrongKind(): string
    {
        return 'That entry isn\'t a product; use update_content for pages and posts.';
    }
}
