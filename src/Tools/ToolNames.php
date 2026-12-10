<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools;

/**
 * Sunrice's tools mention each other by their MCP names; the assistant's
 * tools have names of their own. This puts the assistant's in.
 */
final class ToolNames
{
    public const MAP = [
        'commerce_get_store_info' => 'store_overview',
        'commerce_sales_report' => 'sales_summary',
        'commerce_list_orders' => 'find_orders',
        'commerce_get_order' => 'get_order',
        'commerce_list_products' => 'search_products',
        'commerce_get_product' => 'get_product',
        'commerce_get_store_settings' => 'get_store_settings',
        'commerce_update_store_settings' => 'update_store_settings',
        'cms_save_entry' => 'update_product / update_content',
        'cms_list_entries' => 'list_content',
        'cms_get_entry' => 'get_content',
        'cms_get_menu' => 'get_menu',
        'cms_save_menu' => 'save_menu',
    ];

    public static function rename(string $text): string
    {
        return strtr($text, self::MAP);
    }

    public static function renameIn(mixed $data): mixed
    {
        if (is_string($data)) {
            return self::rename($data);
        }
        if (is_array($data)) {
            return array_map(fn ($item) => self::renameIn($item), $data);
        }

        return $data;
    }
}
