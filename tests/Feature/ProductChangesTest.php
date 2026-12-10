<?php

declare(strict_types=1);

use Laravel\Ai\Tools\Request;
use Sunrice\Admin\Activity\Activity;
use Sunrice\AiAssistant\Models\AssistantChange;
use Sunrice\AiAssistant\Support\AssistantContext;
use Sunrice\AiAssistant\Tools\Write\UpdateContent;
use Sunrice\AiAssistant\Tools\Write\UpdateProduct;
use Sunrice\Commerce\Catalog\Models\Variant;

function runTool(string $class, array $arguments): array
{
    app(AssistantContext::class)->user = auth()->user();

    return json_decode(app($class)->handle(new Request($arguments)), true);
}

it('changes a product through the CMS, records the change with before and after, and logs it as the AI assistant', function () {
    $user = superAdmin();
    $product = product('Sofa Oslo', 4500000);

    $result = runTool(UpdateProduct::class, ['id' => $product->entry_id, 'title' => 'Sofa Oslo 3-seater', 'publish' => true]);

    expect($result['saved'])->toBeTrue()->and($result['changed'])->toBeTrue()
        ->and($result['change']['label'])->toBe('Product “Sofa Oslo 3-seater”')
        ->and(collect($result['changes'])->firstWhere('field', 'title'))->toBe(['field' => 'title', 'before' => 'Sofa Oslo', 'after' => 'Sofa Oslo 3-seater']);
    expect($product->fresh()->title)->toBe('Sofa Oslo 3-seater');

    $change = AssistantChange::query()->sole();
    expect($change->area)->toBe('products')->and($change->kind)->toBe('entry')->and($change->user_id)->toBe($user->id);

    $activity = Activity::query()->where('source', 'ai')->latest('id')->first();
    expect($activity)->not->toBeNull()
        ->and($activity->via)->toBe('AI assistant')
        ->and((string) $activity->user_id)->toBe((string) $user->id);
});

it('undoes a product change: the live product and its draft are as they were', function () {
    superAdmin();
    $product = product('Sofa Oslo', 4500000);
    $data = $product->fresh()->draft_data;
    $data['product']['variants'][0]['price'] = 3900000;

    runTool(UpdateProduct::class, ['id' => $product->entry_id, 'data' => ['product' => $data['product']], 'publish' => true]);
    expect(Variant::query()->where('sku', 'SOFA-OSLO')->value('price'))->toBe(3900000);

    $change = AssistantChange::query()->sole();
    $this->postJson("/admin/ai-assistant/changes/{$change->id}/undo")->assertOk()->assertJsonPath('change.reverted', true);

    expect(Variant::query()->where('sku', 'SOFA-OSLO')->value('price'))->toBe(4500000)
        ->and($product->fresh()->draft_data['product']['variants'][0]['price'])->toBe(4500000)
        ->and(Activity::query()->where('action', 'undid AI change')->exists())->toBeTrue();

    // Once only.
    $this->postJson("/admin/ai-assistant/changes/{$change->id}/undo")->assertStatus(422);
});

it('undoes a draft-only change without publishing anything', function () {
    superAdmin();
    $product = product('Meja Kopi');

    runTool(UpdateProduct::class, ['id' => $product->entry_id, 'title' => 'Meja Kopi Jati', 'publish' => false]);
    expect($product->fresh()->title)->toBe('Meja Kopi')->and($product->fresh()->draft_title)->toBe('Meja Kopi Jati');

    $this->postJson('/admin/ai-assistant/changes/'.AssistantChange::query()->sole()->id.'/undo')->assertOk();
    expect($product->fresh()->draft_title)->toBe('Meja Kopi')->and($product->fresh()->title)->toBe('Meja Kopi');
});

it('undoes changes to the same product newest first', function () {
    superAdmin();
    $product = product('Kursi');
    runTool(UpdateProduct::class, ['id' => $product->entry_id, 'title' => 'Kursi A']);
    runTool(UpdateProduct::class, ['id' => $product->entry_id, 'title' => 'Kursi B']);
    [$first, $second] = AssistantChange::query()->orderBy('id')->get()->all();

    $this->postJson("/admin/ai-assistant/changes/{$first->id}/undo")->assertStatus(422)->assertJsonPath('message', 'The assistant changed this again later. Undo the newer change first.');
    $this->postJson("/admin/ai-assistant/changes/{$second->id}/undo")->assertOk();
    $this->postJson("/admin/ai-assistant/changes/{$first->id}/undo")->assertOk();
    expect($product->fresh()->draft_title)->toBe('Kursi');
});

it('won\'t change pages with the product tool, nor products with the content tool', function () {
    superAdmin();
    $product = product('Lampu');

    $result = runTool(UpdateContent::class, ['id' => $product->entry_id, 'title' => 'x']);
    expect($result['error'])->toBe('That entry is a product; use update_product.');
    expect(AssistantChange::query()->count())->toBe(0);
});

it('puts an edit of a published product live at once, and undo puts the old live text back', function () {
    superAdmin();
    $product = product('Sofa Senja', 4500000);
    $data = $product->fresh()->data;

    $result = runTool(UpdateProduct::class, ['id' => $product->entry_id, 'data' => ['excerpt' => 'Washable linen covers.']]);

    expect($result['live'])->toBeTrue()->and($result['change']['after']['live'])->toBeTrue()
        ->and($product->fresh()->data['excerpt'] ?? null)->toBe('Washable linen covers.');

    $this->postJson("/admin/ai-assistant/changes/{$result['change_id']}/undo")->assertOk();
    expect($product->fresh()->data['excerpt'] ?? null)->toBe($data['excerpt'] ?? null)
        ->and($product->fresh()->status)->toBe('published');
});

it('keeps the change a draft when asked to', function () {
    superAdmin();
    $product = product('Sofa Draft', 4500000);

    $result = runTool(UpdateProduct::class, ['id' => $product->entry_id, 'title' => 'Sofa Draft 2', 'publish' => false]);

    expect($result['live'])->toBeFalse()->and($product->fresh()->title)->toBe('Sofa Draft')
        ->and($product->fresh()->draft_title)->toBe('Sofa Draft 2');
});
