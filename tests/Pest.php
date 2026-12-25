<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Laravel\Ai\Tools\Request;
use Spatie\Permission\Models\Role;
use Sunrice\Admin\Actions\Permissions\SyncPermissions;
use Sunrice\AiAssistant\Support\AssistantContext;
use Sunrice\AiAssistant\Tests\TestCase;
use Sunrice\AiAssistant\Tests\WithoutStoreTestCase;
use Sunrice\AiAssistant\Tools\ToolRegistry;
use Sunrice\Cms\Actions\Entries\CreateEntry;
use Sunrice\Cms\Actions\Entries\PublishEntry;
use Sunrice\Cms\Models\Blueprint;
use Sunrice\Cms\Models\Collection;
use Sunrice\Cms\Models\EntryTranslation;
use Sunrice\Commerce\Catalog\Actions\ScaffoldStore;
use Workbench\App\Models\User;

uses(TestCase::class)->in('Feature');
uses(WithoutStoreTestCase::class)->in('WithoutStore');

/** An admin with these permissions (Sunrice's are synced first), signed in. */
function admin(string ...$permissions): User
{
    app(SyncPermissions::class)->handle();
    $user = User::query()->create(['name' => 'Rina', 'email' => Str::random(6).'@example.com', 'password' => 'password']);
    $user->givePermissionTo(['sunrice.access', ...$permissions]);
    test()->actingAs($user, 'web');

    return $user;
}

function superAdmin(): User
{
    app(SyncPermissions::class)->handle();
    $user = User::query()->create(['name' => 'Owner', 'email' => Str::random(6).'@example.com', 'password' => 'password']);
    $user->assignRole(Role::findOrCreate((string) config('sunrice-admin.super_admin_role', 'super-admin'), 'web'));
    test()->actingAs($user, 'web');

    return $user;
}

/** A published product entry; returns its main translation. */
function product(string $title = 'Sofa Oslo', int $price = 4500000): EntryTranslation
{
    $collection = Collection::query()->where('handle', 'products')->first();
    if ($collection === null) {
        app(ScaffoldStore::class)->handle();
        $collection = Collection::query()->where('handle', 'products')->first();
        if ($collection === null) {
            $definition = collect((require __DIR__.'/../vendor/sunrice/commerce/resources/structure/commerce.php')['blueprints'])->firstWhere('handle', 'product');
            Blueprint::query()->firstOrCreate(['handle' => 'product'], ['title' => 'Product', 'fields' => $definition['fields']]);
            $collection = Collection::query()->create(['handle' => 'products', 'title' => 'Products', 'blueprint' => 'product', 'route' => '/products/{slug}']);
        }
    }
    $translation = app(CreateEntry::class)->handle($collection, ['title' => $title, 'slug' => Str::slug($title),
        'data' => ['product' => ['variants' => [['id' => 'v1', 'sku' => strtoupper(Str::slug($title)), 'price' => $price, 'track_stock' => false]]]]]);

    return app(PublishEntry::class)->handle($translation->fresh());
}

/** A useChat request body with one user message. */
function chatBody(string $text, array $extra = []): array
{
    return ['messages' => [['id' => (string) Str::uuid(), 'role' => 'user', 'parts' => [['type' => 'text', 'text' => $text]]]], ...$extra];
}

/** The text a streamed reply carried. */
function streamedText(string $body): string
{
    $text = '';
    foreach (explode("\n\n", $body) as $frame) {
        $json = json_decode(substr(trim($frame), 6), true);
        if (is_array($json) && ($json['type'] ?? null) === 'text-delta') {
            $text .= $json['delta'];
        }
    }

    return $text;
}

/** Runs an assistant tool as the logged-in admin and decodes its answer. */
function runTool(string $class, array $arguments): array
{
    app(AssistantContext::class)->user = auth()->user();

    return json_decode(app($class)->handle(new Request($arguments)), true);
}

/** Runs one of the assistant's tools by name (an MCP tool or its own) as the logged-in admin, and decodes its answer. */
function useTool(string $name, array $arguments): array
{
    app(AssistantContext::class)->user = auth()->user();
    $tool = app(ToolRegistry::class)->all()[$name] ?? throw new RuntimeException("No tool {$name}");

    return json_decode((string) $tool->handle(new Request($arguments)), true);
}

/** A call the admin must confirm (trash, restore, publish): the card, their Confirm, then the call again. */
function useConfirmedTool(string $name, array $arguments): array
{
    $asked = useTool($name, $arguments);
    if (! ($asked['needs_confirmation'] ?? false)) {
        return $asked;
    }
    test()->postJson("/admin/ai-assistant/confirmations/{$asked['confirmation']['id']}/approve")->assertOk();

    return useTool($name, $asked['call_after_confirm'] ?? $arguments);
}
