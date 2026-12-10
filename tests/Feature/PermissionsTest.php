<?php

declare(strict_types=1);

use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Sunrice\Admin\Panel;
use Sunrice\AiAssistant\Agent\StoreAssistant;
use Sunrice\AiAssistant\Models\AssistantChange;
use Sunrice\AiAssistant\Models\AssistantRequest;
use Sunrice\AiAssistant\Tools\ToolRegistry;
use Workbench\App\Models\User;

it('needs the use permission for the page and the chat', function () {
    admin();

    $this->get('/admin/ai-assistant')->assertForbidden();
    $this->post('/admin/ai-assistant/chat', chatBody('Hi'))->assertForbidden();
});

it('shows the chat page to admins who may use it', function () {
    admin('ai-assistant.use');

    $this->get('/admin/ai-assistant')->assertOk()->assertInertia(fn (Assert $page) => $page->component('AiAssistant/Chat', false)
        ->where('defaultTier', 'general')
        ->where('tiers', [['key' => 'general', 'label' => 'General', 'available' => true]])
        ->where('areas.products', false)->where('areas.orders', false)->where('areas.promotions', false)->where('areas.other', false));
});

it('needs the log permission for the log and usage pages', function () {
    admin('ai-assistant.use');
    $this->get('/admin/ai-assistant/logs')->assertForbidden();
    $this->get('/admin/ai-assistant/usage')->assertForbidden();

    admin('ai-assistant.use', 'ai-assistant.logs.view');
    $this->get('/admin/ai-assistant/logs')->assertOk()->assertInertia(fn (Assert $page) => $page->component('AiAssistant/Logs', false));
    $this->get('/admin/ai-assistant/usage')->assertOk()->assertInertia(fn (Assert $page) => $page->component('AiAssistant/Usage', false));
});

/** An admin with every store and content permission, and these of the assistant's. */
function storeAdmin(string ...$assistant): User
{
    $user = admin(...$assistant);
    $user->givePermissionTo(Permission::query()->where('name', 'like', 'commerce.%')->orWhere('name', 'like', 'cms.%')->pluck('name')->all());

    app(PermissionRegistrar::class)->forgetCachedPermissions();
    test()->actingAs($user = $user->fresh(), 'web');

    return $user;
}

it('gives the model only the reading tools without an area permission', function () {
    product();
    $user = storeAdmin('ai-assistant.use');

    $names = collect(app(ToolRegistry::class)->for($user))->map->name()->all();

    expect($names)->toContain('commerce_list_products', 'commerce_sales_report', 'commerce_get_order', 'cms_list_entries', 'read_template')
        ->not->toContain('cms_save_entry', 'commerce_update_order', 'write_template', 'commerce_update_store_settings', 'cms_save_menu', 'commerce_adjust_stock');
});

it('gives the model each area\'s tools with that area\'s permission only', function () {
    $user = storeAdmin('ai-assistant.use', 'ai-assistant.edit.products');

    $names = collect(app(ToolRegistry::class)->for($user))->map->name()->all();

    // Products: stock, and entries in the product collections (cms_save_entry checks which entry at run time).
    expect($names)->toContain('commerce_adjust_stock', 'cms_save_entry')
        ->not->toContain('cms_save_menu', 'write_template', 'commerce_update_store_settings', 'commerce_update_order', 'commerce_save_voucher');
});

it('leaves out tools switched off in the config', function () {
    $user = storeAdmin('ai-assistant.use', 'ai-assistant.edit.products');
    config(['ai-assistant.tools.except' => ['commerce_adjust_stock', 'commerce_list_products']]);

    expect(collect(app(ToolRegistry::class)->for($user))->map->name()->all())->not->toContain('commerce_adjust_stock', 'commerce_list_products')->toContain('cms_save_entry');
});

it('refuses a change tool called without the area permission', function () {
    admin('ai-assistant.use', 'ai-assistant.edit.content', 'cms.entries.view', 'cms.entries.update');
    $product = product();

    // Content may edit pages, not entries of a product collection.
    $result = useTool('cms_save_entry', ['id' => $product->entry_id, 'title' => 'x']);

    expect($result['error'])->toContain('ai-assistant.edit.products')->and($product->fresh()->draft_title)->not->toBe('x');
});

it('runs tools as the admin: the area permission is not enough without the admin\'s own entry permission', function () {
    admin('ai-assistant.use', 'ai-assistant.edit.products');
    $product = product();

    $result = useTool('cms_save_entry', ['id' => $product->entry_id, 'title' => 'x']);

    expect($result)->toHaveKey('error')->and($product->fresh()->draft_title)->not->toBe('x')
        ->and(AssistantChange::query()->count())->toBe(0);
});

it('only lets admins open their own conversations', function () {
    StoreAssistant::fake(['Hi there']);
    admin('ai-assistant.use');
    $this->post('/admin/ai-assistant/chat', chatBody('Hello'))->streamedContent();
    $conversation = AssistantRequest::query()->sole()->conversation_id;
    $this->getJson("/admin/ai-assistant/conversations/{$conversation}")->assertOk()->assertJsonPath('messages.1.parts.0.text', 'Hi there');

    admin('ai-assistant.use');
    $this->getJson("/admin/ai-assistant/conversations/{$conversation}")->assertNotFound();
    $this->getJson('/admin/ai-assistant/conversations')->assertOk()->assertJsonCount(0, 'conversations');
    $this->post('/admin/ai-assistant/chat', chatBody('Hello', ['conversation_id' => $conversation]))->assertNotFound();
});

it('only lets the admin who asked undo a change, unless they may see the logs', function () {
    superAdmin();
    $product = product();
    useTool('cms_save_entry', ['id' => $product->entry_id, 'title' => 'Changed']);
    $change = AssistantChange::query()->sole();

    admin('ai-assistant.use', 'ai-assistant.edit.products', 'cms.entries.view', 'cms.entries.update');
    $this->postJson("/admin/ai-assistant/changes/{$change->id}/undo")->assertStatus(422)->assertJsonPath('message', 'Only the admin who asked for this change can undo it.');
});

it('nests Chat, Log and Usage under one AI assistant menu item, each behind its permission', function () {
    $menu = fn ($user) => collect(app(Panel::class)->navigationFor($user))->flatMap(fn ($group) => $group['items'])->firstWhere('key', 'ai-assistant');

    $item = $menu(admin('ai-assistant.use', 'ai-assistant.logs.view'));
    expect($item)->not->toBeNull()->and(array_column($item['children'], 'key'))->toBe(['ai-assistant.chat', 'ai-assistant.logs', 'ai-assistant.usage']);

    $item = $menu(admin('ai-assistant.use'));
    expect(array_column($item['children'], 'key'))->toBe(['ai-assistant.chat']);

    $item = $menu(admin('ai-assistant.logs.view'));
    expect(array_column($item['children'], 'key'))->toBe(['ai-assistant.logs', 'ai-assistant.usage']);

    expect($menu(admin()))->toBeNull();
    // Not top-level any more.
    expect(collect(app(Panel::class)->navigationFor(admin('ai-assistant.use', 'ai-assistant.logs.view')))->flatMap(fn ($group) => $group['items'])->pluck('key'))
        ->not->toContain('ai-assistant.logs', 'ai-assistant.usage');
});
