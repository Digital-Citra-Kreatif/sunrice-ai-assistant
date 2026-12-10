<?php

declare(strict_types=1);

use Sunrice\Admin\Activity\Activity;
use Sunrice\AiAssistant\Changes\Journal;
use Sunrice\AiAssistant\Models\AssistantChange;
use Sunrice\Cms\Models\Entry;
use Sunrice\Cms\Models\EntryTranslation;
use Sunrice\Cms\Models\Revision;
use Sunrice\Commerce\Catalog\Models\Variant;

it('changes a product with the CMS tool, records before and after, and logs it as the AI assistant', function () {
    $user = superAdmin();
    $product = product('Sofa Oslo', 4500000);

    $result = useConfirmedTool('cms_save_entry', ['id' => $product->entry_id, 'title' => 'Sofa Oslo 3-seater', 'publish' => true]);

    expect($result['result']['saved'])->toBeTrue()->and($result['changed'])->toBeTrue()
        ->and($result['change']['label'])->toContain('Sofa Oslo 3-seater')
        ->and($result['change']['kind'])->toBe('journal')
        ->and($result['change']['after']['live'])->toBeTrue()
        ->and(collect($result['change']['before']['rows'])->first(fn ($row) => str_ends_with($row['field'], 'title')))
        ->toMatchArray(['before' => 'Sofa Oslo', 'after' => 'Sofa Oslo 3-seater']);
    expect($product->fresh()->title)->toBe('Sofa Oslo 3-seater');

    $change = AssistantChange::query()->sole();
    expect($change->area)->toBe('products')->and($change->tool)->toBe('cms_save_entry')->and($change->user_id)->toBe($user->id);

    $activity = Activity::query()->where('source', 'ai')->latest('id')->first();
    expect($activity)->not->toBeNull()
        ->and($activity->via)->toBe('AI assistant')
        ->and((string) $activity->user_id)->toBe((string) $user->id);
});

it('undoes a published product change: the live product, its variants and its draft are as they were', function () {
    superAdmin();
    $product = product('Sofa Oslo', 4500000);
    $data = $product->fresh()->draft_data;
    $data['product']['variants'][0]['price'] = 3900000;

    useConfirmedTool('cms_save_entry', ['id' => $product->entry_id, 'data' => ['product' => $data['product']], 'publish' => true]);
    expect(Variant::query()->where('sku', 'SOFA-OSLO')->value('price'))->toBe(3900000);

    $change = AssistantChange::query()->sole();
    $this->postJson("/admin/ai-assistant/changes/{$change->id}/undo")->assertOk()->assertJsonPath('change.reverted', true);

    expect(Variant::query()->where('sku', 'SOFA-OSLO')->value('price'))->toBe(4500000)
        ->and($product->fresh()->draft_data['product']['variants'][0]['price'])->toBe(4500000)
        ->and($product->fresh()->data['product']['variants'][0]['price'])->toBe(4500000)
        ->and(Activity::query()->where('action', 'undid AI change')->exists())->toBeTrue();

    // Once only.
    $this->postJson("/admin/ai-assistant/changes/{$change->id}/undo")->assertStatus(422);
});

it('records a draft-only save (a query update) and undoes it without publishing anything', function () {
    superAdmin();
    $product = product('Meja Kopi');

    $result = useTool('cms_save_entry', ['id' => $product->entry_id, 'title' => 'Meja Kopi Jati']);
    expect($result['changed'])->toBeTrue()->and($result['change']['after']['live'])->toBeFalse()
        ->and($product->fresh()->title)->toBe('Meja Kopi')->and($product->fresh()->draft_title)->toBe('Meja Kopi Jati');

    $this->postJson('/admin/ai-assistant/changes/'.AssistantChange::query()->sole()->id.'/undo')->assertOk();
    expect($product->fresh()->draft_title)->toBe('Meja Kopi')->and($product->fresh()->title)->toBe('Meja Kopi');
});

it('won\'t undo a change when the record was changed again since', function () {
    superAdmin();
    $product = product('Kursi');
    useTool('cms_save_entry', ['id' => $product->entry_id, 'title' => 'Kursi A']);
    useTool('cms_save_entry', ['id' => $product->entry_id, 'title' => 'Kursi B']);
    [$first, $second] = AssistantChange::query()->orderBy('id')->get()->all();

    $this->postJson("/admin/ai-assistant/changes/{$first->id}/undo")->assertStatus(422);
    $this->postJson("/admin/ai-assistant/changes/{$second->id}/undo")->assertOk();
    $this->postJson("/admin/ai-assistant/changes/{$first->id}/undo")->assertOk();
    expect($product->fresh()->draft_title)->toBe('Kursi');
});

it('reports a call that changed nothing without a card', function () {
    superAdmin();
    $product = product('Lampu');

    $result = useTool('cms_save_entry', ['id' => $product->entry_id, 'title' => 'Lampu']);

    expect($result['changed'])->toBeFalse()->and(AssistantChange::query()->count())->toBe(0);
});

it('undoes a new entry by moving it to the trash, never for good', function () {
    superAdmin();
    product('Seed');

    $result = useTool('cms_save_entry', ['collection' => 'products', 'title' => 'Bangku Taman']);
    $id = $result['result']['id'];
    expect(Entry::query()->whereKey($id)->exists())->toBeTrue();

    $this->postJson("/admin/ai-assistant/changes/{$result['change_id']}/undo")->assertOk();
    expect(Entry::query()->whereKey($id)->exists())->toBeFalse()
        ->and(Entry::onlyTrashed()->whereKey($id)->exists())->toBeTrue();
});

it('refuses to undo a newly created entry when it was edited later', function () {
    superAdmin();
    product('Seed');

    $created = useTool('cms_save_entry', ['collection' => 'products', 'title' => 'Bangku Kayu']);
    useTool('cms_save_entry', ['id' => $created['result']['id'], 'title' => 'Bangku Kayu Jati']);

    $this->postJson("/admin/ai-assistant/changes/{$created['change_id']}/undo")->assertStatus(422);
    expect(Entry::query()->whereKey($created['result']['id'])->exists())->toBeTrue();
});

it('rechecks native CMS permissions before undoing a journal change', function () {
    superAdmin();
    $product = product('Lemari', 3500000);
    $result = useConfirmedTool('cms_save_entry', ['id' => $product->entry_id, 'title' => 'Lemari Jati', 'publish' => true]);

    admin('ai-assistant.use', 'ai-assistant.logs.view', 'ai-assistant.edit.products');
    $this->postJson("/admin/ai-assistant/changes/{$result['change_id']}/undo")->assertStatus(422);
    expect($product->fresh()->title)->toBe('Lemari Jati');
});

it('omits revision snapshots and index book-keeping rows from the change card while keeping them for undo', function () {
    superAdmin();
    $product = product('Senja Sofa', 4500000);

    $result = useConfirmedTool('cms_save_entry', [
        'id' => $product->entry_id,
        'data' => ['excerpt' => 'A low, deep linen sofa — Limited showroom preview'],
        'publish' => true,
    ]);

    expect($result['changed'])->toBeTrue()
        ->and(Revision::query()->where('entry_translation_id', $product->id)->exists())->toBeTrue();
    $fields = collect($result['change']['before']['rows'])->pluck('field')->all();
    expect($fields)->toBe(['excerpt'])
        ->and(collect($fields)->filter(fn (string $f) => str_contains($f, 'Revision') || str_contains($f, 'data.product.')))->toBeEmpty();

    // Also verify directly with a Journal containing Revision + media_usages + references alongside an EntryTranslation diff.
    $journal = new Journal(models: [
        [
            'class' => EntryTranslation::class,
            'connection' => null,
            'table' => 'sunrice_entry_translations',
            'key_name' => 'id',
            'key' => 5,
            'op' => 'updated',
            'before' => ['draft_data' => ['excerpt' => 'Old excerpt']],
            'after' => ['draft_data' => ['excerpt' => 'New excerpt']],
        ],
        [
            'class' => Revision::class,
            'connection' => null,
            'table' => 'sunrice_revisions',
            'key_name' => 'id',
            'key' => 57,
            'op' => 'created',
            'before' => null,
            'after' => ['user_id' => 3, 'title' => 'Senja Sofa', 'data' => ['product' => ['type' => 'variable', 'sku' => 'SENJA-1']]],
        ],
        [
            'class' => null,
            'connection' => null,
            'table' => 'sunrice_media_usages',
            'key_name' => 'id',
            'key' => 331,
            'op' => 'deleted',
            'before' => ['id' => 331, 'media_id' => 9],
            'after' => null,
        ],
    ]);

    expect($journal->rows())->toBe([
        ['field' => 'excerpt', 'before' => 'Old excerpt', 'after' => 'New excerpt'],
    ]);

    // Undo still works cleanly on the real entry edit.
    $this->postJson("/admin/ai-assistant/changes/{$result['change_id']}/undo")->assertOk();
    expect($product->fresh()->data['excerpt'] ?? null)->not->toBe('A low, deep linen sofa — Limited showroom preview');
});
