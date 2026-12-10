<?php

declare(strict_types=1);

use Laravel\Ai\Tools\Request;
use Sunrice\AiAssistant\Support\AssistantContext;
use Sunrice\AiAssistant\Tools\ToolRegistry;

beforeEach(function () {
    superAdmin();
    app(AssistantContext::class)->user = auth()->user();
});

it('answers the read-only store questions', function (string $tool, array $arguments) {
    product('Oak table', 1_500_000);
    $class = app(ToolRegistry::class)->all()[$tool];
    $result = json_decode(app($class)->handle(new Request($arguments)), true);

    expect($result)->not->toHaveKey('error', null)->and($result)->toHaveKey('store_data');
})->with([
    'store overview' => ['store_overview', []],
    'sales summary' => ['sales_summary', []],
    'low stock' => ['low_stock', []],
    'find orders' => ['find_orders', []],
    'search products' => ['search_products', ['search' => 'Oak']],
    'list content' => ['list_content', []],
    'store settings' => ['get_store_settings', []],
]);
