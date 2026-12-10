<?php

declare(strict_types=1);

use Laravel\Ai\Tools\Request;
use Sunrice\AiAssistant\Models\AssistantChange;
use Sunrice\AiAssistant\Support\AssistantContext;
use Sunrice\AiAssistant\Tools\Write\SaveMenu;
use Sunrice\AiAssistant\Tools\Write\UpdateStoreSettings;
use Sunrice\Cms\Ai\GetMenu;
use Sunrice\Cms\Models\Menu;
use Sunrice\Commerce\Settings\StoreSettings;

beforeEach(function () {
    superAdmin();
    app(AssistantContext::class)->user = auth()->user();
});

it('saves a menu and undo brings the old items back', function () {
    $menu = Menu::query()->create(['handle' => 'main', 'title' => 'Main']);
    app(SaveMenu::class)->handle(new Request(['handle' => 'main', 'items' => [['url' => '/shop', 'labels' => ['en' => 'Shop', 'id' => 'Toko']]]]));
    AssistantChange::query()->delete();

    $result = json_decode(app(SaveMenu::class)->handle(new Request(['handle' => 'main', 'items' => [
        ['url' => '/shop', 'labels' => ['en' => 'Shop', 'id' => 'Toko']],
        ['url' => '/sale', 'labels' => ['en' => 'Sale', 'id' => 'Diskon']],
    ]])), true);

    expect($result)->toHaveKey('changed', true, json_encode($result))->and($result['change']['after']['text'])->toContain('Sale');
    expect($menu->fresh()->items()->count())->toBe(2);

    $this->postJson("/admin/ai-assistant/changes/{$result['change_id']}/undo")->assertOk();
    $items = GetMenu::tree($menu->fresh()->items->all(), null);
    expect($items)->toHaveCount(1)->and($items[0]['url'])->toBe('/shop');
});

it('changes a store setting and undo restores it', function () {
    $tool = app(UpdateStoreSettings::class);
    $tool->handle(new Request(['section' => 'general', 'values' => ['name' => 'Old shop', 'brand_color' => '#112233']]));
    AssistantChange::query()->delete();

    $result = json_decode($tool->handle(new Request(['section' => 'general', 'values' => ['name' => 'New shop']])), true);

    expect($result)->toHaveKey('changed', true, json_encode($result))
        ->and($result['change']['before']['rows'][0])->toBe(['field' => 'name', 'before' => 'Old shop', 'after' => 'New shop'])->and(settingValue('name'))->toBe('New shop');

    $this->postJson("/admin/ai-assistant/changes/{$result['change_id']}/undo")->assertOk();
    expect(settingValue('name'))->toBe('Old shop')->and(settingValue('brand_color'))->toBe('#112233');
});

function settingValue(string $field): mixed
{
    app()->forgetInstance(StoreSettings::class);

    return app(StoreSettings::class)->section('general')[$field] ?? null;
}

it('won\'t change secret settings', function () {
    $result = json_decode(app(UpdateStoreSettings::class)->handle(new Request(['section' => 'payments', 'values' => ['server_key' => 'x']])), true);

    expect($result['error'])->toContain('secrets');
});
