<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Ai\Models\Conversation;
use Sunrice\Account\Profiles\Models\Profile;
use Sunrice\Admin\Media\Media;
use Sunrice\Admin\Media\MediaFolder;
use Sunrice\AiAssistant\Agent\StoreAssistant;
use Sunrice\AiAssistant\Models\AssistantChange;
use Sunrice\AiAssistant\Models\AssistantRequest;
use Sunrice\Cms\Models\Collection;
use Sunrice\Cms\Models\Entry;
use Sunrice\Cms\Models\EntryTranslation;
use Sunrice\Cms\Models\GlobalSet;
use Sunrice\Cms\Models\Menu;
use Sunrice\Cms\Models\MenuItem;
use Sunrice\Cms\Models\Redirect;
use Sunrice\Cms\Models\Revision;
use Sunrice\Cms\Models\Taxonomy;
use Sunrice\Cms\Models\Term;
use Sunrice\Commerce\Catalog\Models\Product;
use Sunrice\Commerce\Catalog\Models\Variant;
use Sunrice\Commerce\Promotions\Vouchers\Voucher;
use Workbench\App\Models\User;

/** Makes a change with one of the assistant's tools (pressing Confirm when it asks) and returns it. */
function changeWith(string $tool, array $arguments): AssistantChange
{
    $result = useConfirmedTool($tool, $arguments);
    expect($result)->toHaveKey('change_id');

    return AssistantChange::query()->findOrFail($result['change_id']);
}

/** The person's Undo of this change. */
function undoOf(AssistantChange $change): TestResponse
{
    return test()->postJson("/admin/ai-assistant/changes/{$change->id}/undo");
}

/** Whether all that the change kept is as it was before it ($undone), or as the change left it. */
function expectUndone(AssistantChange $change, bool $undone): void
{
    foreach ($change->snapshotData()['models'] as $row) {
        $now = (array) DB::table($row['table'])->where($row['key_name'], $row['key'])->first();
        // Not compared: columns the database or a save keeps itself.
        foreach (array_diff_key((array) $row[$undone ? 'before' : 'after'], array_flip(['updated_at', 'version', 'synced_at', 'search_text'])) as $column => $value) {
            if ($row['op'] === 'updated') {
                $decode = fn (mixed $v): mixed => is_string($v) && json_validate($v) ? json_decode($v, true) : (is_bool($v) ? (int) $v : $v);
                expect($decode($now[$column]))->toEqual($decode($value), "{$row['table']}.{$column}");
            }
        }
    }
    foreach ($change->snapshotData()['settings'] as $row) {
        $now = DB::table('sunrice_settings')->where('key', $row['key'])->value('values');
        expect(json_decode((string) $now, true))->toEqual(json_decode((string) $row[$undone ? 'before' : 'after'], true));
    }
}

function term(string $title = 'Merah'): Term
{
    $taxonomy = Taxonomy::query()->firstOrCreate(['handle' => 'warna'], ['title' => 'Warna']);

    return Term::query()->findOrFail(useTool('cms_save_term', ['taxonomy' => $taxonomy->handle, 'title' => $title])['result']['id']);
}

function mediaFile(): Media
{
    Storage::fake('local');
    Storage::fake('public')->put('aia/sofa.jpg', 'sofa-image');

    return Media::query()->forceCreate(['disk' => 'public', 'path' => 'aia/sofa.jpg', 'filename' => 'sofa.jpg', 'mime_type' => 'image/jpeg', 'size' => 10]);
}

function plainUser(): User
{
    return User::query()->create(['name' => 'Budi', 'email' => 'budi@example.com', 'password' => 'password']);
}

function flashSale(string $name): array
{
    return ['values' => ['name' => $name, 'active' => true, 'dates' => ['start' => now()->addDay()->toIso8601String(), 'end' => now()->addDays(2)->toIso8601String()],
        'items' => [['target' => [['type' => 'product', 'id' => Product::query()->value('id')]], 'discount_type' => 'percent_off', 'percent' => 10]]]];
}

function pricingRule(string $name): array
{
    return ['values' => ['name' => $name, 'active' => true, 'audience' => 'everyone', 'scope' => 'products', 'quantity_basis' => 'variant',
        'targets' => [['type' => 'product', 'id' => Product::query()->value('id')]], 'tiers' => [['min_qty' => 2, 'type' => 'percent_off', 'percent' => 5]]]];
}

dataset('changes', [
    // what => [the rights it takes, the assistant's area, the change]
    'an entry\'s draft' => [['cms.entries.update'], 'products', fn () => changeWith('cms_save_entry', ['id' => product()->entry_id, 'title' => 'B'])],
    'an entry, saved and published' => [['cms.entries.update', 'cms.entries.publish'], 'products', fn () => changeWith('cms_save_entry', ['id' => product()->entry_id, 'title' => 'B', 'publish' => true])],
    'an entry published' => [['cms.entries.publish'], 'products', function () {
        useTool('cms_save_entry', ['id' => $id = product()->entry_id, 'title' => 'B']);

        return changeWith('cms_publish_entry', ['id' => $id]);
    }],
    'an entry taken off the site' => [['cms.entries.publish'], 'products', fn () => changeWith('cms_unpublish_entry', ['id' => product()->entry_id])],
    'a new entry' => [['cms.entries.delete'], 'products', function () {
        product();

        return changeWith('cms_save_entry', ['collection' => 'products', 'title' => 'Bangku', 'publish' => true]);
    }],
    'a copy of an entry' => [['cms.entries.delete'], 'products', fn () => changeWith('cms_manage_entry', ['id' => product()->entry_id, 'action' => 'duplicate'])],
    'an entry\'s older version' => [['cms.entries.update'], 'content', function () {
        useConfirmedTool('cms_save_entry', ['id' => product()->entry_id, 'title' => 'B', 'publish' => true]);

        return changeWith('cms_entry_revisions', ['action' => 'restore', 'revision_id' => Revision::query()->min('id')]);
    }],
    'an entry in the trash' => [['cms.entries.delete'], 'products', fn () => changeWith('cms_trash_entry', ['id' => product()->entry_id])],
    'an entry out of the trash' => [['cms.entries.delete'], 'products', function () {
        useConfirmedTool('cms_trash_entry', ['id' => $id = product()->entry_id]);

        return changeWith('cms_trash_entry', ['id' => $id, 'restore' => true]);
    }],
    'the order of entries' => [['cms.entries.update'], 'content', function () {
        $ids = [product('A')->entry_id, product('B')->entry_id];
        Collection::query()->where('handle', 'products')->update(['ordered' => true]);

        return changeWith('cms_reorder', ['type' => 'entries', 'in' => 'products', 'ids' => array_reverse($ids)]);
    }],
    'the homepage' => [['cms.settings.site'], 'products', fn () => changeWith('cms_manage_entry', ['id' => product()->entry_id, 'action' => 'set_homepage'])],
    'a listing page' => [['cms.entries.update'], 'content', function () {
        product();

        return changeWith('cms_save_listing', ['collection' => 'products', 'data' => [], 'seo' => ['title' => 'Semua']]);
    }],
    'a new term' => [['cms.terms.delete'], 'content', function () {
        term();

        return AssistantChange::query()->latest('id')->firstOrFail();
    }],
    'a term' => [['cms.terms.update'], 'content', fn () => changeWith('cms_save_term', ['taxonomy' => 'warna', 'id' => term()->id, 'title' => 'Biru'])],
    'the order of terms' => [['cms.terms.update'], 'content', fn () => changeWith('cms_reorder', ['type' => 'terms', 'in' => 'warna', 'ids' => array_reverse([term('A')->id, term('B')->id])])],
    'a menu' => [['cms.menus.update'], 'layout', function () {
        Menu::query()->create(['handle' => 'main', 'title' => 'Main']);
        useTool('cms_save_menu', ['handle' => 'main', 'items' => [['url' => '/a', 'labels' => ['id' => 'A']]]]);

        return changeWith('cms_save_menu', ['handle' => 'main', 'items' => [['url' => '/b', 'labels' => ['id' => 'B']]]]);
    }],
    'the order of a menu' => [['cms.menus.update'], 'content', function () {
        Menu::query()->create(['handle' => 'main', 'title' => 'Main']);
        useTool('cms_save_menu', ['handle' => 'main', 'items' => [['url' => '/a', 'labels' => ['id' => 'A']], ['url' => '/b', 'labels' => ['id' => 'B']]]]);

        return changeWith('cms_reorder', ['type' => 'menu_items', 'in' => 'main', 'ids' => MenuItem::query()->orderByDesc('id')->pluck('id')->all()]);
    }],
    'a menu\'s title' => [['cms.menus.view', 'cms.menus.update', 'cms.menus.configure'], 'other', fn () => changeWith('save_record', ['resource' => 'menus',
        'id' => (string) Menu::query()->create(['handle' => 'main', 'title' => 'Main'])->id, 'values' => ['title' => 'Utama']])],
    'globals' => [['cms.globals.update'], 'content', function () {
        useTool('cms_save_blueprint', ['handle' => 'contact', 'title' => 'Contact', 'fields' => [['handle' => 'phone', 'type' => 'text', 'label' => 'Phone']]]);
        GlobalSet::query()->create(['handle' => 'contact', 'title' => 'Contact', 'blueprint' => 'contact']);

        return changeWith('cms_save_globals', ['set' => 'contact', 'data' => ['phone' => '021']]);
    }],
    'a blueprint' => [['cms.blueprints.update'], 'other', function () {
        product();

        return changeWith('cms_save_blueprint', ['handle' => 'product', 'title' => 'Barang']);
    }],
    'a file\'s text' => [['sunrice.media.update'], 'content', fn () => changeWith('update_media', ['id' => mediaFile()->id, 'alt' => 'Sofa'])],
    'a file in the trash' => [['sunrice.media.delete'], 'content', fn () => changeWith('manage_media', ['action' => 'trash', 'id' => mediaFile()->id])],
    'a file moved' => [['sunrice.media.update'], 'content', fn () => changeWith('manage_media', ['action' => 'move', 'ids' => [mediaFile()->id], 'folder_id' => MediaFolder::query()->create(['name' => 'Foto'])->id])],
    'a folder\'s name' => [['sunrice.media.update'], 'content', fn () => changeWith('manage_media', ['action' => 'rename_folder', 'folder_id' => MediaFolder::query()->create(['name' => 'Foto'])->id, 'name' => 'Gambar'])],
    'a product' => [['cms.entries.view', 'cms.entries.update', 'cms.entries.publish'], 'other', function () {
        product();

        return changeWith('commerce_update_product', ['product' => 'SOFA-OSLO', 'variants' => [['variant' => 'SOFA-OSLO', 'price' => 1000]], 'publish' => true]);
    }],
    'stock' => [['commerce.inventory.adjust'], 'products', function () {
        product();
        Variant::query()->update(['track_stock' => true]);

        return changeWith('commerce_adjust_stock', ['variant' => 'SOFA-OSLO', 'quantity' => 5]);
    }],
    'a new voucher' => [['commerce.vouchers.manage'], 'promotions', fn () => changeWith('commerce_save_voucher', ['values' => ['code' => 'V', 'name' => 'V', 'type' => 'percent', 'value' => 5, 'active' => true]])],
    'a voucher' => [['commerce.vouchers.manage'], 'promotions', function () {
        useTool('commerce_save_voucher', ['values' => ['code' => 'V', 'name' => 'V', 'type' => 'percent', 'value' => 5, 'active' => true]]);

        return changeWith('commerce_save_voucher', ['id' => Voucher::query()->value('id'), 'values' => ['active' => false]]);
    }],
    'a flash sale' => [['commerce.flash-sales.manage'], 'promotions', function () {
        product();
        $sale = useConfirmedTool('commerce_save_flash_sale', flashSale('A'));

        return changeWith('commerce_save_flash_sale', ['id' => $sale['result']['id'], 'values' => ['name' => 'B']]);
    }],
    'a pricing rule' => [['commerce.pricing-rules.manage'], 'promotions', function () {
        product();
        $rule = useConfirmedTool('commerce_save_pricing_rule', pricingRule('A'));

        return changeWith('commerce_save_pricing_rule', ['id' => $rule['result']['id'], 'values' => ['name' => 'B']]);
    }],
    'the targets of a pricing rule' => [['commerce.pricing-rules.manage'], 'promotions', function () {
        product('A');
        $rule = useConfirmedTool('commerce_save_pricing_rule', pricingRule('A'));
        product('B');

        return changeWith('commerce_save_pricing_rule', ['id' => $rule['result']['id'], 'values' => ['targets' => [['type' => 'product', 'id' => Product::query()->max('id')]]]]);
    }],
    'a store module' => [['commerce.settings.features'], 'settings', fn () => changeWith('commerce_set_store_feature', ['feature' => 'wishlist', 'on' => false])],
    'a store setting' => [['commerce.settings.general'], 'settings', fn () => changeWith('commerce_update_store_settings', ['section' => 'general', 'values' => ['name' => 'Toko']])],
    'a panel setting' => [['sunrice.settings.security'], 'settings', fn () => changeWith('update_settings', ['section' => 'security', 'values' => ['strongPasswords' => false]])],
    'site code' => [['cms.settings.code'], 'settings', fn () => changeWith('update_settings', ['section' => 'code', 'values' => ['head' => '<!-- a -->']])],
    'a user' => [['sunrice.users.view', 'sunrice.users.update'], 'other', fn () => changeWith('save_record', ['resource' => 'users', 'id' => (string) plainUser()->id, 'values' => ['email' => 'new@example.com']])],
    'an action on an account' => [['account.accounts.view', 'account.accounts.update'], 'other', fn () => changeWith('run_action', ['resource' => 'accounts', 'action' => 'verify', 'ids' => [(string) plainUser()->id]])],
    'a record in the trash' => [['cms.taxonomies.view', 'cms.taxonomies.delete'], 'other', fn () => changeWith('delete_record', ['resource' => 'taxonomies', 'id' => (string) Taxonomy::query()->create(['handle' => 'warna', 'title' => 'Warna'])->id])],
]);

it('undoes a change only for who may make it now, and also after they lost the right to', function (array $rights, string $area, Closure $make) {
    superAdmin();
    $change = $make();
    expect($change->area)->toBe($area)->and($change->after['undoable'])->toBeTrue();
    $assistant = ['ai-assistant.use', 'ai-assistant.logs.view', 'ai-assistant.edit.'.$area];

    // Without each of the rights, someone who may see the log; then their own change after the right was taken away.
    foreach ($rights as $right) {
        admin(...$assistant, ...array_diff($rights, [$right]));
        undoOf($change)->assertStatus(422)->assertJsonPath('change.after.undoable', false);
    }
    $person = admin(...$assistant, ...$rights);
    $change->update(['user_id' => $person->id]);
    $person->revokePermissionTo($rights);
    undoOf($change)->assertStatus(422)->assertJsonPath('change.after.undoable', false);
    expectUndone($change, false);

    $person->givePermissionTo($rights);
    undoOf($change)->assertOk()->assertJsonPath('change.reverted', true);
    expectUndone($change, true);
})->with('changes');

it('never deletes what has no trash, whoever undoes it', function (string $tool, Closure $arguments, string $table) {
    superAdmin();
    $change = changeWith($tool, $arguments());
    $made = DB::table($table)->count();

    expect($change->after['undoable'])->toBeFalse();
    undoOf($change)->assertStatus(422);
    // A change of an older version doesn't say so itself.
    $change->update(['after' => [...$change->after, 'undoable' => true]]);
    undoOf($change)->assertStatus(422)->assertJsonPath('message', 'Undo would delete this for good, because it has no trash. Delete it in the admin instead.');
    expect(DB::table($table)->count())->toBe($made);
})->with([
    'a user' => ['save_record', fn () => ['resource' => 'users', 'values' => ['name' => 'Baru', 'email' => 'baru@example.com', 'invite' => true]], 'users'],
    'a role' => ['save_record', fn () => ['resource' => 'roles', 'values' => ['name' => 'editor', 'permissions' => []]], 'roles'],
    'a menu' => ['save_record', fn () => ['resource' => 'menus', 'values' => ['title' => 'Main', 'handle' => 'main']], 'sunrice_menus'],
    'a redirect' => ['save_record', fn () => ['resource' => 'redirects', 'values' => ['from_path' => '/a', 'to_url' => '/b', 'status' => '301']], 'sunrice_redirects'],
    'a language of an entry' => ['cms_translate_entry', fn () => ['id' => product()->entry_id, 'locale' => 'en'], 'sunrice_entry_translations'],
    'a language of a term' => ['cms_save_term', fn () => ['taxonomy' => 'warna', 'id' => term()->id, 'title' => 'Red', 'locale' => 'en'], 'sunrice_term_translations'],
    'a blueprint' => ['cms_save_blueprint', fn () => ['handle' => 'foo', 'title' => 'Foo', 'fields' => [['handle' => 'a', 'type' => 'text', 'label' => 'A']]], 'sunrice_blueprints'],
    'a media folder' => ['manage_media', fn () => ['action' => 'create_folder', 'name' => 'Foto'], 'sunrice_media_folders'],
    'a flash sale' => ['commerce_save_flash_sale', function () {
        product();

        return flashSale('A');
    }, 'commerce_flash_sales'],
    'a pricing rule' => ['commerce_save_pricing_rule', function () {
        product();

        return pricingRule('A');
    }, 'commerce_price_rules'],
]);

it('moves a new entry to the trash whole: restored, it has its text and versions again', function () {
    superAdmin();
    product();
    $change = changeWith('cms_save_entry', ['collection' => 'products', 'title' => 'Bangku', 'publish' => true]);
    $id = Entry::query()->max('id');

    undoOf($change)->assertOk();
    expect(Entry::query()->find($id))->toBeNull();

    Entry::onlyTrashed()->findOrFail($id)->restore();
    $text = EntryTranslation::query()->where('entry_id', $id)->sole();
    expect($text->title)->toBe('Bangku')->and($text->revisions()->count())->toBe(1);
});

it('lets a translator undo their own language, and not the main one', function () {
    superAdmin();
    $entry = product()->entry_id;
    useTool('cms_translate_entry', ['id' => $entry, 'locale' => 'en']);
    $theirs = changeWith('cms_save_entry', ['id' => $entry, 'locale' => 'en', 'title' => 'Couch']);
    $main = changeWith('cms_save_entry', ['id' => $entry, 'title' => 'Sofa Baru']);

    admin('ai-assistant.use', 'ai-assistant.logs.view', 'ai-assistant.edit.products', 'cms.entries.view', 'cms.entries.translate');
    undoOf($main)->assertStatus(422);
    undoOf($theirs)->assertOk();
});

it('refuses a change when another section or record in it is not theirs', function () {
    superAdmin();
    $setting = changeWith('commerce_update_store_settings', ['section' => 'general', 'values' => ['name' => 'Toko']]);
    $boss = User::query()->findOrFail(superAdmin()->id);
    superAdmin();
    $address = changeWith('save_record', ['resource' => 'users', 'id' => (string) $boss->id, 'values' => ['email' => 'new@example.com']]);

    admin('ai-assistant.use', 'ai-assistant.logs.view', 'ai-assistant.edit.settings', 'ai-assistant.edit.other', 'commerce.settings.taxes', 'sunrice.users.view', 'sunrice.users.update');
    undoOf($setting)->assertStatus(422);
    // Someone with more access than they have.
    undoOf($address)->assertStatus(422);
    expect($boss->fresh()->email)->toBe('new@example.com');
});

it('refuses a change that no check covers', function (string $tool, string $table) {
    superAdmin();
    $change = AssistantChange::query()->create(['area' => 'other', 'kind' => 'journal', 'tool' => $tool, 'label' => 'Something', 'after' => [], 'snapshot' => json_encode(['models' => [
        ['class' => null, 'connection' => null, 'table' => $table, 'key_name' => 'id', 'key' => 1, 'op' => 'updated', 'before' => ['a' => 1], 'after' => ['a' => 2]]]])]);

    undoOf($change)->assertStatus(422)->assertJsonPath('message', 'You don\'t have permission to undo this change.');
})->with([
    'rows of no known record' => ['run_action', 'things'],
    'only rows that belong to a record' => ['run_action', 'sunrice_revisions'],
    'a tool that is gone' => ['old_tool', 'sunrice_menu_items'],
    'a tool that asks more than its own permission' => ['commerce_update_order', 'commerce_orders'],
]);

it('says nothing about someone else\'s change, chat, file or card', function () {
    superAdmin();
    $user = plainUser();
    StoreAssistant::fake(['Done']);
    $this->post('/admin/ai-assistant/chat', chatBody('Change the address'))->streamedContent();
    $request = AssistantRequest::query()->sole();
    $change = changeWith('save_record', ['resource' => 'users', 'id' => (string) $user->id, 'values' => ['email' => 'private@example.com']]);
    $change->update(['conversation_id' => $request->conversation_id, 'request_id' => $request->id]);
    $file = $this->post('/admin/ai-assistant/attachments', ['file' => UploadedFile::fake()->createWithContent('list.txt', 'private@example.com')])->json('id');
    $card = useTool('delete_record', ['resource' => 'taxonomies', 'id' => (string) Taxonomy::query()->create(['handle' => 'warna', 'title' => 'Warna'])->id])['confirmation']['id'];

    $edits = ['ai-assistant.edit.other', 'sunrice.users.view', 'sunrice.users.update'];
    admin('ai-assistant.use', ...$edits);
    $answers = [
        undoOf($change),
        $this->postJson('/admin/ai-assistant/changes/999999/undo'),
        $this->getJson("/admin/ai-assistant/conversations/{$request->conversation_id}"),
        $this->get("/admin/ai-assistant/c/{$request->conversation_id}"),
        $this->patchJson("/admin/ai-assistant/conversations/{$request->conversation_id}", ['title' => 'Mine']),
        $this->get("/admin/ai-assistant/attachments/{$file}"),
        $this->postJson("/admin/ai-assistant/confirmations/{$card}/approve"),
        $this->postJson("/admin/ai-assistant/confirmations/{$card}/cancel"),
    ];
    // The same answer as for a change that isn't there.
    expect($answers[0]->json('message'))->toBe($answers[1]->json('message'));
    foreach ($answers as $answer) {
        $answer->assertNotFound();
        expect($answer->getContent())->not->toContain('private@example.com')->not->toContain('Warna');
    }
    $this->getJson("/admin/ai-assistant/logs/{$request->id}")->assertForbidden();
    // Nor about one whose maker isn't known.
    $change->update(['user_id' => null]);
    undoOf($change)->assertNotFound();

    admin('ai-assistant.use', 'ai-assistant.logs.view', ...$edits);
    undoOf($change)->assertOk();
});

it('shows Undo in the chat only when it would work', function () {
    $person = admin('ai-assistant.use', 'ai-assistant.edit.other', 'sunrice.users.view', 'sunrice.users.update');
    StoreAssistant::fake(['Done']);
    $this->post('/admin/ai-assistant/chat', chatBody('Change the address'))->streamedContent();
    $chat = Conversation::query()->sole()->id;
    $user = plainUser();
    $changes = [];
    foreach (range(1, 20) as $i) {
        $changes[] = changeWith('save_record', ['resource' => 'users', 'id' => (string) $user->id, 'values' => ['name' => 'Budi '.Str::random(4)]])->id;
    }
    AssistantChange::query()->update(['conversation_id' => $chat]);
    $shown = fn () => $this->getJson("/admin/ai-assistant/conversations/{$chat}")->assertOk()->json("changes.{$changes[0]}.after.undoable");

    // A few small queries for each change, no more.
    DB::enableQueryLog();
    expect($shown())->toBeTrue()->and(count(DB::getQueryLog()))->toBeLessThan(20 * 7 + 20);
    $person->revokePermissionTo('sunrice.users.update');
    expect($shown())->toBeFalse();
});

it('undoes a new address of a published entry, with its redirects', function () {
    superAdmin();
    $id = product()->entry_id;
    $move = fn (string $slug) => changeWith('cms_save_entry', ['id' => $id, 'slug' => $slug, 'publish' => true]);
    $slug = fn () => EntryTranslation::query()->where('entry_id', $id)->value('slug');
    // Who may publish it, without a right for redirects.
    $editor = fn () => admin('ai-assistant.use', 'ai-assistant.logs.view', 'ai-assistant.edit.products', 'cms.entries.view', 'cms.entries.update', 'cms.entries.publish');

    $there = $move('kursi');
    $redirects = Redirect::query()->pluck('to_url', 'from_path')->all();
    $editor();
    undoOf($there)->assertOk();
    expect($redirects)->not->toBe([])->and($slug())->toBe('sofa-oslo')->and(Redirect::query()->count())->toBe(0);

    // Back to the old address: the redirects from it go, and come back.
    superAdmin();
    $move('kursi');
    $back = $move('sofa-oslo');
    $editor();
    undoOf($back)->assertOk();
    expect($slug())->toBe('kursi')->and(Redirect::query()->pluck('to_url', 'from_path')->all())->toBe($redirects);
});

it('undoes what an account\'s screen saves beside the user', function (string $tool, array $arguments) {
    superAdmin();
    $user = plainUser();
    Profile::forUser($user)->forceFill(['phone' => '0811', 'deletion_requested_at' => now()])->save();
    $change = changeWith($tool, ['resource' => 'accounts', ...$arguments, ...($tool === 'run_action' ? ['ids' => [(string) $user->id]] : ['id' => (string) $user->id])]);

    admin('ai-assistant.use', 'ai-assistant.logs.view', 'ai-assistant.edit.other', 'sunrice.users.view', 'sunrice.users.update');
    undoOf($change)->assertStatus(422);
    admin('ai-assistant.use', 'ai-assistant.logs.view', 'ai-assistant.edit.other', 'account.accounts.view', 'account.accounts.update');
    undoOf($change)->assertOk();
    $profile = Profile::query()->where('user_id', $user->id)->sole();
    expect($profile->phone)->toBe('0811')->and($profile->deletion_requested_at)->not->toBeNull();
})->with([
    'a phone' => ['save_record', ['values' => ['phone' => '0822']]],
    'a dismissed request' => ['run_action', ['action' => 'dismiss-deletion']],
]);

it('keeps a product whose first publish is undone, so it can be published again', function () {
    superAdmin();
    product();
    useTool('cms_save_entry', ['collection' => 'products', 'title' => 'Bangku', 'data' => ['product' => ['variants' => [['id' => 'v2', 'sku' => 'BANGKU', 'price' => 1000, 'track_stock' => true, 'initial_stock' => 7]]]]]);
    $id = Entry::query()->max('id');
    $change = changeWith('cms_publish_entry', ['id' => $id]);

    undoOf($change)->assertOk();
    expect(EntryTranslation::query()->where('entry_id', $id)->sole()->isPublished())->toBeFalse();

    useConfirmedTool('cms_publish_entry', ['id' => $id]);
    $variant = Variant::query()->where('sku', 'BANGKU')->sole();
    expect($variant->price)->toBe(1000)->and($variant->stock_quantity)->toBe(7)
        ->and(Product::query()->where('entry_id', $id)->sole()->id)->toBe($variant->product_id);
});

it('keeps nothing of a sign-out or a lock, and puts nothing back from an older change', function () {
    superAdmin();
    $user = plainUser();
    $user->forceFill(['remember_token' => 'before'])->save();
    $act = fn (string $action) => useTool('run_action', ['resource' => 'users', 'action' => $action, 'ids' => [(string) $user->id]]);
    expect($act('sign-out')['changed'])->toBeFalse()->and($act('lock')['changed'])->toBeFalse()->and(AssistantChange::query()->count())->toBe(0);

    $row = fn (string $table, array $before, array $after) => ['class' => null, 'connection' => null, 'table' => $table, 'key_name' => 'id', 'key' => $user->id, 'op' => 'updated', 'before' => $before, 'after' => $after];
    $user->forceFill(['name' => 'Baru', 'remember_token' => 'now'])->save();
    $older = fn (array ...$rows) => AssistantChange::query()->create(['area' => 'other', 'kind' => 'journal', 'tool' => 'run_action', 'label' => 'Older', 'after' => [], 'snapshot' => json_encode(['models' => $rows])]);
    undoOf($older($row('users', ['remember_token' => 'before'], ['remember_token' => 'now']), $row('sunrice_account_security', ['signed_out_at' => null], ['signed_out_at' => 'x'])))
        ->assertStatus(422)->assertJsonPath('message', 'This kind of change can\'t be undone from the chat.');
    undoOf($older($row('users', ['name' => 'Budi', 'remember_token' => 'before'], ['name' => 'Baru', 'remember_token' => 'now'])))->assertOk();
    expect($user->fresh())->name->toBe('Budi')->remember_token->toBe('now');
});

it('puts back an admin\'s own name, and not their own email address', function () {
    $person = admin('ai-assistant.use', 'ai-assistant.logs.view', 'ai-assistant.edit.other', 'sunrice.users.view', 'sunrice.users.update');
    $change = function (array $values) use ($person): AssistantChange {
        superAdmin();

        return changeWith('save_record', ['resource' => 'users', 'id' => (string) $person->id, 'values' => $values]);
    };

    $name = $change(['name' => 'Baru']);
    test()->actingAs($person->fresh(), 'web');
    undoOf($name)->assertOk();
    $email = $change(['email' => 'new@example.com']);
    test()->actingAs($person->fresh(), 'web');
    undoOf($email)->assertStatus(422);
    expect($person->fresh())->name->toBe('Rina')->email->toBe('new@example.com');
    superAdmin();
    undoOf($email)->assertOk();
});
