<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools;

use Illuminate\Contracts\Auth\Access\Authorizable;

/**
 * The assistant's tools, by name. Only whitelisted tools exist: no shell,
 * no files beyond the theme's templates and stylesheets, no SQL, no
 * deleting. Apps add their own with AiAssistant::tool() (see README).
 */
final class ToolRegistry
{
    /** @var array<string, class-string<AssistantTool>> */
    private array $tools = [
        'store_overview' => Read\StoreOverview::class,
        'sales_summary' => Read\SalesSummary::class,
        'low_stock' => Read\LowStock::class,
        'find_orders' => Read\FindOrders::class,
        'get_order' => Read\GetOrder::class,
        'search_products' => Read\SearchProducts::class,
        'get_product' => Read\GetProduct::class,
        'list_content' => Read\ListContent::class,
        'get_content' => Read\GetContent::class,
        'get_store_settings' => Read\GetStoreSettings::class,
        'get_menu' => Read\GetMenu::class,
        'list_templates' => Read\ListTemplates::class,
        'read_template' => Read\ReadTemplate::class,
        'read_stylesheet' => Read\ReadStylesheet::class,
        'update_product' => Write\UpdateProduct::class,
        'update_content' => Write\UpdateContent::class,
        'save_menu' => Write\SaveMenu::class,
        'update_store_settings' => Write\UpdateStoreSettings::class,
        'write_template' => Write\WriteTemplate::class,
        'write_stylesheet' => Write\WriteStylesheet::class,
    ];

    /** @param  class-string<AssistantTool>  $class */
    public function add(string $name, string $class): void
    {
        $this->tools[$name] = $class;
    }

    /** @return array<string, class-string<AssistantTool>> */
    public function all(): array
    {
        return $this->tools;
    }

    /**
     * The tools switched on in config('ai-assistant.tools') that this admin may use.
     *
     * @return list<AssistantTool>
     */
    public function for(Authorizable $user): array
    {
        $enabled = (array) config('ai-assistant.tools', []);
        $tools = [];
        foreach ($this->tools as $name => $class) {
            if (! in_array($name, $enabled, true)) {
                continue;
            }
            $tool = app($class);
            if ($tool->availableTo($user)) {
                $tools[] = $tool;
            }
        }

        return $tools;
    }
}
