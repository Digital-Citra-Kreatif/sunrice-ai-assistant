<?php

declare(strict_types=1);

use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Tools\Request;
use Sunrice\AiAssistant\Agent\StoreAssistant;
use Sunrice\AiAssistant\Models\AssistantChange;
use Sunrice\AiAssistant\Models\AssistantRequest;
use Sunrice\AiAssistant\Support\AssistantContext;
use Sunrice\AiAssistant\Tools\ToolRegistry;
use Sunrice\AiAssistant\Tools\Write\UpdateProduct;

it('needs the use permission for the page and the chat', function () {
    admin();

    $this->get('/admin/ai-assistant')->assertForbidden();
    $this->post('/admin/ai-assistant/chat', chatBody('Hi'))->assertForbidden();
});

it('shows the chat page to admins who may use it', function () {
    admin('ai-assistant.use');

    $this->get('/admin/ai-assistant')->assertOk()->assertInertia(fn (Assert $page) => $page->component('AiAssistant/Chat', false)
        ->where('defaultModel', 'openrouter:anthropic/claude-sonnet-5.5')
        ->where('areas.products', false)
        ->has('models', 5));
});

it('needs the log permission for the log and usage pages', function () {
    admin('ai-assistant.use');
    $this->get('/admin/ai-assistant/logs')->assertForbidden();
    $this->get('/admin/ai-assistant/usage')->assertForbidden();

    admin('ai-assistant.use', 'ai-assistant.logs.view');
    $this->get('/admin/ai-assistant/logs')->assertOk()->assertInertia(fn (Assert $page) => $page->component('AiAssistant/Logs', false));
    $this->get('/admin/ai-assistant/usage')->assertOk()->assertInertia(fn (Assert $page) => $page->component('AiAssistant/Usage', false));
});

it('gives the model only the reading tools without an area permission', function () {
    $user = admin('ai-assistant.use');

    $names = collect(app(ToolRegistry::class)->for($user))->map->name()->all();

    expect($names)->toContain('search_products', 'sales_summary', 'low_stock', 'get_order')
        ->not->toContain('update_product', 'update_content', 'write_template', 'update_store_settings', 'save_menu');
});

it('gives the model each area\'s tools with that area\'s permission only', function () {
    $user = admin('ai-assistant.use', 'ai-assistant.edit.products');

    $names = collect(app(ToolRegistry::class)->for($user))->map->name()->all();

    expect($names)->toContain('update_product')->not->toContain('update_content', 'write_template', 'update_store_settings');
});

it('leaves out tools switched off in the config', function () {
    $user = admin('ai-assistant.use', 'ai-assistant.edit.products');
    config(['ai-assistant.tools' => ['search_products']]);

    expect(collect(app(ToolRegistry::class)->for($user))->map->name()->all())->toBe(['search_products']);
});

it('refuses a change tool called without the area permission', function () {
    admin('ai-assistant.use', 'cms.entries.view', 'cms.entries.update');
    $product = product();
    app(AssistantContext::class)->user = auth()->user();

    $result = json_decode(app(UpdateProduct::class)->handle(new Request(['id' => $product->entry_id, 'title' => 'x'])), true);

    expect($result['error'])->toContain('ai-assistant.edit.products')->and($product->fresh()->draft_title)->not->toBe('x');
});

it('runs tools as the admin: the area permission is not enough without the admin\'s own entry permission', function () {
    admin('ai-assistant.use', 'ai-assistant.edit.products');
    $product = product();
    app(AssistantContext::class)->user = auth()->user();

    $result = json_decode(app(UpdateProduct::class)->handle(new Request(['id' => $product->entry_id, 'title' => 'x'])), true);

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
    app(AssistantContext::class)->user = auth()->user();
    app(UpdateProduct::class)->handle(new Request(['id' => $product->entry_id, 'title' => 'Changed']));
    $change = AssistantChange::query()->sole();

    admin('ai-assistant.use', 'ai-assistant.edit.products', 'cms.entries.view', 'cms.entries.update');
    $this->postJson("/admin/ai-assistant/changes/{$change->id}/undo")->assertStatus(422)->assertJsonPath('message', 'Only the admin who asked for this change can undo it.');
});
