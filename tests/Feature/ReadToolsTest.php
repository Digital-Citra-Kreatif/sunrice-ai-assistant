<?php

declare(strict_types=1);

use Sunrice\AiAssistant\Support\AssistantContext;

beforeEach(function () {
    superAdmin();
    app(AssistantContext::class)->user = auth()->user();
});

it('answers the read-only store questions', function (string $tool, array $arguments) {
    product('Oak table', 1_500_000);
    $result = useTool($tool, $arguments);

    expect($result)->not->toHaveKey('error')->and($result)->toHaveKey('store_data');
})->with([
    'store info' => ['commerce_get_store_info', []],
    'sales report' => ['commerce_sales_report', []],
    'low stock' => ['commerce_list_products', ['stock' => 'low']],
    'list orders' => ['commerce_list_orders', []],
    'search products' => ['commerce_list_products', ['search' => 'Oak']],
    'list content' => ['cms_list_entries', ['collection' => 'products']],
    'store settings' => ['commerce_get_store_settings', []],
]);
