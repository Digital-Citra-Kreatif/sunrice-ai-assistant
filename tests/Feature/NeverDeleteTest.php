<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Sunrice\Admin\Media\Media;
use Sunrice\AiAssistant\Models\AssistantChange;
use Sunrice\AiAssistant\Tools\ToolPolicy;
use Sunrice\AiAssistant\Tools\ToolRegistry;
use Sunrice\Cms\Models\Entry;
use Sunrice\Cms\Models\Taxonomy;

beforeEach(fn () => superAdmin());

/** Calls the tool, the admin presses Confirm on its card, and the model calls again with confirm: true. */
function trashConfirmed(string $tool, array $arguments): array
{
    $asked = useTool($tool, $arguments);
    expect($asked['needs_confirmation'] ?? null)->toBeTrue()
        ->and($asked['confirmation']['what'])->toContain('trash')->toContain('restored')
        ->and($asked['confirmation']['title'])->toStartWith('Move to trash: ')->not->toContain('_');
    test()->postJson("/admin/ai-assistant/confirmations/{$asked['confirmation']['id']}/approve")->assertOk();

    return useTool($tool, [...$arguments, 'confirm' => true]);
}

it('moves an entry to the trash only after the admin confirms, and Undo restores it', function () {
    $entry = product()->entry_id;

    // The model saying confirm: true on its own isn't enough.
    $asked = useTool('cms_trash_entry', ['id' => $entry, 'confirm' => true]);
    expect($asked['needs_confirmation'])->toBeTrue()
        ->and(Entry::query()->find($entry))->not->toBeNull()
        ->and(AssistantChange::query()->count())->toBe(0);

    $result = trashConfirmed('cms_trash_entry', ['id' => $entry]);

    expect($result['changed'])->toBeTrue()->and($result['note'])->toContain('trash')
        ->and(Entry::query()->find($entry))->toBeNull()
        ->and(Entry::onlyTrashed()->find($entry))->not->toBeNull();

    $this->postJson("/admin/ai-assistant/changes/{$result['change_id']}/undo")->assertOk();
    expect(Entry::query()->find($entry))->not->toBeNull();
});

it('moves a media file to the trash after the admin confirms', function () {
    Storage::fake('public')->put('aia/sofa.jpg', 'sofa-image');
    Storage::fake('local');
    $media = Media::query()->forceCreate(['disk' => 'public', 'path' => 'aia/sofa.jpg', 'filename' => 'sofa.jpg', 'mime_type' => 'image/jpeg', 'size' => 10]);

    $result = trashConfirmed('manage_media', ['action' => 'trash', 'id' => $media->id]);

    Storage::disk('public')->assertMissing('aia/sofa.jpg');
    expect($result['changed'])->toBeTrue()
        ->and(Media::query()->find($media->id))->toBeNull()
        ->and(Media::withTrashed()->find($media->id)?->trashed())->toBeTrue();
});

it('moves a record of a resource with a trash there after the admin confirms', function () {
    $taxonomy = Taxonomy::query()->create(['handle' => 'aia_tags', 'title' => 'AIA tags']);

    $result = trashConfirmed('delete_record', ['resource' => 'taxonomies', 'id' => (string) $taxonomy->id]);

    expect($result['changed'])->toBeTrue()
        ->and(Taxonomy::query()->find($taxonomy->id))->toBeNull()
        ->and(Taxonomy::withTrashed()->find($taxonomy->id))->not->toBeNull();
});

it('refuses every permanent delete on the server', function (string $tool, array $arguments) {
    $entry = product()->entry_id;
    $arguments = array_map(fn ($value) => $value === 'ENTRY' ? $entry : $value, $arguments);

    $result = useTool($tool, $arguments);

    expect($result['error'])->toContain('never deletes anything permanently')
        ->and(Entry::withTrashed()->find($entry)?->trashed())->toBeFalse()
        ->and(AssistantChange::query()->count())->toBe(0);
})->with([
    'an entry, deleted' => ['cms_manage_entry', ['id' => 'ENTRY', 'action' => 'delete']],
    'an entry, a delete flag' => ['cms_manage_entry', ['id' => 'ENTRY', 'delete' => true]],
    'an entry, trashed by force' => ['cms_trash_entry', ['id' => 'ENTRY', 'force' => true]],
    'an entry, trashed permanently' => ['cms_trash_entry', ['id' => 'ENTRY', 'permanent' => true]],
    'media, deleted' => ['manage_media', ['action' => 'delete', 'id' => 1]],
    'a media folder, deleted' => ['manage_media', ['action' => 'delete_folder', 'folder_id' => 1]],
    'a trash, emptied' => ['manage_media', ['action' => 'empty_trash']],
    'a record without a trash' => ['delete_record', ['resource' => 'redirects', 'id' => '1']],
    'a record of no resource' => ['delete_record', ['resource' => 'nope', 'id' => '1']],
    'a force delete action' => ['run_action', ['resource' => 'collections', 'action' => 'forceDelete', 'ids' => ['1']]],
    'a purge action' => ['run_action', ['resource' => 'collections', 'action' => 'purge', 'ids' => ['1']]],
]);

it('never offers tools that delete for good', function () {
    $names = array_keys(app(ToolRegistry::class)->all());
    $policy = app(ToolPolicy::class);

    expect($names)->toContain('cms_trash_entry', 'manage_media', 'delete_record')
        ->not->toContain('cms_delete_submissions')
        ->and($policy->offers('cms_delete_submissions'))->toBeFalse()
        ->and($policy->offers('commerce_purge_carts'))->toBeFalse()
        ->and($policy->offers('empty_trash'))->toBeFalse()
        ->and(fn () => $policy->refuseDeleting('cms_delete_submissions', ['ids' => [1]]))->toThrow(Exception::class, 'never deletes anything permanently');
});

it('undoes a created entry into the trash, not for good', function () {
    $result = useTool('cms_manage_entry', ['id' => product()->entry_id, 'action' => 'duplicate']);
    expect($result['changed'])->toBeTrue();
    $copy = Entry::query()->latest('id')->value('id');

    $this->postJson("/admin/ai-assistant/changes/{$result['change_id']}/undo")->assertOk();

    expect(Entry::query()->find($copy))->toBeNull()
        ->and(Entry::onlyTrashed()->find($copy))->not->toBeNull();
});

it('takes the confirmed trash call with "restore": false added, the same call', function () {
    $entry = product()->entry_id;
    $asked = useTool('cms_trash_entry', ['id' => $entry]);
    $this->postJson("/admin/ai-assistant/confirmations/{$asked['confirmation']['id']}/approve")->assertOk();

    expect(useTool('cms_trash_entry', ['id' => $entry, 'restore' => false, 'confirm' => true]))->toHaveKey('changed', true)
        ->and(Entry::query()->find($entry))->toBeNull()
        ->and(Entry::withTrashed()->find($entry)?->trashed())->toBeTrue();
});
