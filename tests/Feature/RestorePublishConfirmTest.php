<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Sunrice\Admin\Media\Media;
use Sunrice\AiAssistant\Models\AssistantChange;
use Sunrice\AiAssistant\Tools\ConfirmationGate;
use Sunrice\AiAssistant\Tools\ConfirmLabel;
use Sunrice\AiAssistant\Tools\ToolPolicy;
use Sunrice\Cms\Actions\Entries\TrashEntry as Trash;
use Sunrice\Cms\Models\Entry;
use Sunrice\Cms\Models\EntryTranslation;

beforeEach(fn () => superAdmin());

/** The model calls (even with confirm: true): a card, nothing done. Then the admin presses Confirm and the model repeats call_after_confirm. */
function confirmedCall(string $tool, array $arguments, string $title): array
{
    $changes = AssistantChange::query()->count();
    $asked = useTool($tool, [...$arguments, 'confirm' => true]);
    expect($asked['needs_confirmation'] ?? null)->toBeTrue()
        ->and($asked['confirmation']['title'])->toBe($title)
        ->and($asked['confirmation']['what'])->toBe($title)
        ->and(AssistantChange::query()->count())->toBe($changes);
    test()->postJson("/admin/ai-assistant/confirmations/{$asked['confirmation']['id']}/approve")->assertOk();

    return useTool($tool, $asked['call_after_confirm']);
}

function editedDraft(EntryTranslation $product, string $title): void
{
    expect(useTool('cms_save_entry', ['id' => $product->entry_id, 'title' => $title]))->toHaveKey('changed', true)->not->toHaveKey('needs_confirmation');
}

it('restores an entry from the trash only after the admin confirms', function () {
    $entry = Entry::query()->findOrFail(product()->entry_id);
    app(Trash::class)->handle($entry);

    $result = confirmedCall('cms_trash_entry', ['id' => $entry->id, 'restore' => true], 'Restore from trash: product “Sofa Oslo”');

    expect($result['changed'])->toBeTrue()->and(Entry::query()->find($entry->id))->not->toBeNull();
});

it('refuses a restore the admin didn\'t confirm, and after Cancel', function () {
    $entry = Entry::query()->findOrFail(product()->entry_id);
    app(Trash::class)->handle($entry);

    $asked = useTool('cms_trash_entry', ['id' => $entry->id, 'restore' => true, 'confirm' => true]);
    $this->postJson("/admin/ai-assistant/confirmations/{$asked['confirmation']['id']}/cancel")->assertOk();

    expect(useTool('cms_trash_entry', $asked['call_after_confirm']))->toHaveKey('needs_confirmation', true)
        ->and(Entry::onlyTrashed()->find($entry->id))->not->toBeNull();
});

it('restores a media file from the trash only after the admin confirms', function () {
    Storage::fake('public')->put('aia/sofa.jpg', 'sofa-image');
    Storage::fake('local');
    $media = Media::query()->forceCreate(['disk' => 'public', 'path' => 'aia/sofa.jpg', 'filename' => 'sofa.jpg', 'mime_type' => 'image/jpeg', 'size' => 10]);
    $media->delete();

    $result = confirmedCall('manage_media', ['action' => 'restore', 'id' => $media->id], 'Restore from trash: file “sofa.jpg”');

    expect(Storage::disk('public')->get('aia/sofa.jpg'))->toBe('sofa-image');
    expect($result['result']['restored'] ?? null)->toBeTrue()->and(Media::query()->find($media->id))->not->toBeNull();
});

it('asks before putting a code backup back', function () {
    $asked = useTool('code_backups', ['action' => 'restore', 'id' => '20261210-120000-write_template-abc123']);

    expect($asked['needs_confirmation'])->toBeTrue()
        ->and($asked['confirmation']['title'])->toBe('Restore backup: “20261210-120000-write_template-abc123”');
});

it('publishes an entry only after the admin confirms, while a draft edit applies directly', function () {
    $product = product();
    editedDraft($product, 'Sofa Oslo Grande');
    expect($product->fresh()->hasUnpublishedChanges())->toBeTrue();

    $result = confirmedCall('cms_publish_entry', ['id' => $product->entry_id], 'Publish: product “Sofa Oslo Grande”');

    expect($result['changed'])->toBeTrue()
        ->and($product->fresh()->hasUnpublishedChanges())->toBeFalse()
        ->and($product->fresh()->title)->toBe('Sofa Oslo Grande');
});

it('asks before a save that publishes', function () {
    $product = product();

    $result = confirmedCall('cms_save_entry', ['id' => $product->entry_id, 'title' => 'Sofa Oslo Mini', 'publish' => true], 'Publish: product “Sofa Oslo”');

    expect($result['changed'])->toBeTrue()->and($product->fresh()->title)->toBe('Sofa Oslo Mini')
        ->and($product->fresh()->hasUnpublishedChanges())->toBeFalse();
});

it('asks before Commerce publishes a product', function () {
    $product = product();
    editedDraft($product, 'Sofa Oslo Grande');

    $result = confirmedCall('commerce_update_product', ['product' => (string) $product->entry_id, 'variants' => [['variant' => 'SOFA-OSLO', 'price' => 4600000]], 'publish' => true], 'Publish: product “Sofa Oslo Grande”');

    expect($result['changed'])->toBeTrue()->and($product->fresh()->hasUnpublishedChanges())->toBeFalse();
});

it('unpublishes without a card', function () {
    $product = product();

    expect(useTool('cms_unpublish_entry', ['id' => $product->entry_id]))->toHaveKey('changed', true)->not->toHaveKey('needs_confirmation');
});

it('lets the admin Undo a confirmed publish and restore without another card', function () {
    $product = product();
    editedDraft($product, 'Sofa Oslo Grande');
    $published = confirmedCall('cms_publish_entry', ['id' => $product->entry_id], 'Publish: product “Sofa Oslo Grande”');

    $this->postJson("/admin/ai-assistant/changes/{$published['change_id']}/undo")->assertOk()->assertJsonMissingPath('needs_confirmation');
    expect($product->fresh()->title)->toBe('Sofa Oslo');

    $entry = Entry::query()->findOrFail($product->entry_id);
    app(Trash::class)->handle($entry);
    $restored = confirmedCall('cms_trash_entry', ['id' => $entry->id, 'restore' => true], 'Restore from trash: product “Sofa Oslo Grande”');
    $this->postJson("/admin/ai-assistant/changes/{$restored['change_id']}/undo")->assertOk();
    expect(Entry::onlyTrashed()->find($entry->id))->not->toBeNull();
});

it('knows which calls restore or publish', function (string $tool, array $arguments, ?string $asks) {
    expect(app(ToolPolicy::class)->asksFirst($tool, $arguments))->toBe($asks);
})->with([
    ['cms_trash_entry', ['id' => 1, 'restore' => true], 'restore'],
    ['cms_trash_entry', ['id' => 1], 'trash'],
    ['manage_media', ['action' => 'restore', 'id' => 1], 'restore'],
    ['code_backups', ['action' => 'restore', 'id' => 'x'], 'restore'],
    ['code_backups', ['action' => 'list'], null],
    ['run_action', ['resource' => 'posts', 'action' => 'restore', 'ids' => [1]], 'restore'],
    ['run_action', ['resource' => 'posts', 'action' => 'publish', 'ids' => [1]], 'publish'],
    ['run_action', ['resource' => 'posts', 'action' => 'unpublish', 'ids' => [1]], null],
    ['acme_restore_post', ['id' => 1], 'restore'],
    ['cms_publish_entry', ['id' => 1], 'publish'],
    ['cms_save_entry', ['id' => 1, 'publish' => true], 'publish'],
    ['cms_save_entry', ['id' => 1, 'title' => 'x'], null],
    ['commerce_update_product', ['product' => '1', 'publish' => true], 'publish'],
    ['cms_unpublish_entry', ['id' => 1], null],
    ['cms_entry_revisions', ['id' => 1, 'action' => 'restore', 'revision_id' => 2], null],
]);

it('labels the cards in Indonesian too', function () {
    $product = product();
    $label = app(ConfirmLabel::class);

    expect($label->for('cms_publish_entry', ['id' => $product->entry_id], null, 'id', 'publish'))->toBe('Terbitkan: product “Sofa Oslo”')
        ->and($label->for('cms_trash_entry', ['id' => $product->entry_id, 'restore' => true], null, 'id', 'restore'))->toBe('Pulihkan dari tempat sampah: product “Sofa Oslo”')
        ->and($label->for('cms_save_entry', ['collection' => 'products', 'title' => 'Kursi Baru', 'publish' => true], null, 'en', 'publish'))->toBe('Publish: product “Kursi Baru”');
});

it('tells the model the exact confirmed call when it repeats it with arguments added, instead of a second card', function () {
    $product = product();
    editedDraft($product, 'Sofa Oslo Grande');
    $asked = useTool('cms_publish_entry', ['id' => $product->entry_id]);
    $this->postJson("/admin/ai-assistant/confirmations/{$asked['confirmation']['id']}/approve")->assertOk();

    $drifted = useTool('cms_publish_entry', ['id' => $product->entry_id, 'locale' => 'en', 'confirm' => true]);
    expect($drifted)->not->toHaveKey('needs_confirmation')
        ->and($drifted['error'] ?? '')->toContain('exactly these arguments')->toContain('"id":'.$product->entry_id)
        ->and($product->fresh()->hasUnpublishedChanges())->toBeTrue()
        ->and(useTool('cms_publish_entry', ['id' => $product->entry_id, 'locale' => 'true']))->not->toHaveKey('needs_confirmation');

    expect(useTool('cms_publish_entry', $asked['call_after_confirm']))->toHaveKey('changed', true)
        ->and($product->fresh()->hasUnpublishedChanges())->toBeFalse();
});

it('ends the reminder with the admin\'s next message: another call then gets its own card', function () {
    $product = product();
    $asked = useTool('cms_publish_entry', ['id' => $product->entry_id]);
    $this->postJson("/admin/ai-assistant/confirmations/{$asked['confirmation']['id']}/approve")->assertOk();
    $gate = app(ConfirmationGate::class);

    expect($gate->justApproved(auth()->user()))->toBeTrue()
        ->and($gate->justApproved(auth()->user()))->toBeFalse()
        ->and(useTool('cms_publish_entry', ['id' => $product->entry_id, 'locale' => 'en']))->toHaveKey('needs_confirmation', true);
});

it('takes a confirmed call with an empty argument added as the same call, and runs what the card showed', function () {
    $product = product();
    editedDraft($product, 'Sofa Oslo Grande');
    $asked = useTool('cms_publish_entry', ['id' => $product->entry_id]);
    $this->postJson("/admin/ai-assistant/confirmations/{$asked['confirmation']['id']}/approve")->assertOk();

    expect(useTool('cms_publish_entry', ['id' => $product->entry_id, 'published_at' => '', 'locale' => null, 'confirm' => true]))->toHaveKey('changed', true)
        ->and($product->fresh()->hasUnpublishedChanges())->toBeFalse();
});

it('titles the change card in plain past tense, never with a tool name', function () {
    $id = product()->entry_id;
    $label = app(ConfirmLabel::class);

    expect($label->done('cms_trash_entry', ['id' => $id], 'trash'))->toBe('Moved to trash: product “Sofa Oslo”')
        ->and($label->done('cms_trash_entry', ['id' => $id, 'restore' => true], 'restore'))->toBe('Restored from trash: product “Sofa Oslo”')
        ->and($label->done('cms_publish_entry', ['id' => $id], 'publish'))->toBe('Published: product “Sofa Oslo”')
        ->and($label->done('cms_unpublish_entry', ['id' => $id], null))->toBe('Unpublished: product “Sofa Oslo”')
        ->and($label->done('cms_save_entry', ['id' => $id], null))->toBe('Updated: product “Sofa Oslo”')
        ->and($label->done('code_backups', ['action' => 'restore', 'id' => '2026-12-01'], 'restore'))->toBe('Restored backup: “2026-12-01”')
        ->and($label->done('cms_trash_entry', ['id' => $id, 'restore' => true], 'restore', 'id'))->toBe('Dipulihkan dari tempat sampah: product “Sofa Oslo”')
        ->and($label->done('cms_trash_entry', ['id' => $id], 'trash', 'id'))->toBe('Dipindahkan ke tempat sampah: product “Sofa Oslo”')
        ->and($label->done('cms_publish_entry', ['id' => $id], 'publish', 'id'))->toBe('Diterbitkan: product “Sofa Oslo”');
});

it('falls back to "Changed: …" for a tool it does not know', function () {
    $label = app(ConfirmLabel::class);

    expect($label->done('commerce_sync_widgets', [], null, 'en', 'Header menu'))->toBe('Changed: “Header menu”')
        ->and($label->done('commerce_sync_widgets', [], null, 'id'))->toBe('Diubah:')
        ->and($label->done('commerce_sync_widgets', [], null))->not->toContain('sync')->not->toContain('_');
});
