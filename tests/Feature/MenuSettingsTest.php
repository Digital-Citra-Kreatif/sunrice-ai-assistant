<?php

declare(strict_types=1);

use Sunrice\AiAssistant\Models\AssistantChange;
use Sunrice\Cms\Ai\GetMenu;
use Sunrice\Cms\Models\Menu;
use Sunrice\Commerce\Settings\StoreSettings;

beforeEach(fn () => superAdmin());

it('saves a menu with the CMS tool and undo brings the old items back', function () {
    $menu = Menu::query()->create(['handle' => 'main', 'title' => 'Main']);
    useTool('cms_save_menu', ['handle' => 'main', 'items' => [['url' => '/shop', 'labels' => ['en' => 'Shop', 'id' => 'Toko']]]]);
    AssistantChange::query()->delete();

    $result = useTool('cms_save_menu', ['handle' => 'main', 'items' => [
        ['url' => '/shop', 'labels' => ['en' => 'Shop', 'id' => 'Toko']],
        ['url' => '/sale', 'labels' => ['en' => 'Sale', 'id' => 'Diskon']],
    ]]);

    expect($result)->toHaveKey('changed', true, json_encode($result))
        ->and($result['change']['area'])->toBe('layout')
        ->and(json_encode($result['change']['before']['rows']))->toContain('/sale');
    expect($menu->fresh()->items()->count())->toBe(2);

    $this->postJson("/admin/ai-assistant/changes/{$result['change_id']}/undo")->assertOk();
    $items = GetMenu::tree($menu->fresh()->items->all(), null);
    expect($items)->toHaveCount(1)->and($items[0]['url'])->toBe('/shop');
});

it('changes a store setting and undo restores it', function () {
    useTool('commerce_update_store_settings', ['section' => 'general', 'values' => ['name' => 'Old shop', 'brand_color' => '#112233']]);
    AssistantChange::query()->delete();

    $result = useTool('commerce_update_store_settings', ['section' => 'general', 'values' => ['name' => 'New shop']]);

    expect($result)->toHaveKey('changed', true, json_encode($result))
        ->and($result['change']['area'])->toBe('settings')
        ->and($result['change']['before']['rows'][0])->toBe(['field' => 'values.general.name', 'before' => 'Old shop', 'after' => 'New shop'])
        ->and(settingValue('name'))->toBe('New shop');

    $this->postJson("/admin/ai-assistant/changes/{$result['change_id']}/undo")->assertOk();
    expect(settingValue('name'))->toBe('Old shop')->and(settingValue('brand_color'))->toBe('#112233');
});

it('won\'t undo a setting changed again since', function () {
    $result = useTool('commerce_update_store_settings', ['section' => 'general', 'values' => ['name' => 'First']]);
    useTool('commerce_update_store_settings', ['section' => 'general', 'values' => ['name' => 'Second']]);

    $this->postJson("/admin/ai-assistant/changes/{$result['change_id']}/undo")->assertStatus(422);
    expect(settingValue('name'))->toBe('Second');
});

function settingValue(string $field): mixed
{
    app()->forgetInstance(StoreSettings::class);

    return app(StoreSettings::class)->section('general')[$field] ?? null;
}

it('won\'t set keys, secrets or passwords', function () {
    $result = useTool('commerce_update_store_settings', ['section' => 'payments', 'values' => ['server_key' => 'x']]);

    expect($result['error'])->toContain('secrets');
});
