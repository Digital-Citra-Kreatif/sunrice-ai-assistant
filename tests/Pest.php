<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Laravel\Ai\Models\Conversation as LaravelConversation;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Tools\Request;
use Spatie\Permission\Models\Role;
use Sunrice\Admin\Actions\Permissions\SyncPermissions;
use Sunrice\Admin\Panels;
use Sunrice\AiAssistant\Customers\Changes\Card;
use Sunrice\AiAssistant\Customers\Changes\Cards;
use Sunrice\AiAssistant\Customers\Conversation;
use Sunrice\AiAssistant\Customers\CustomerSettings;
use Sunrice\AiAssistant\Customers\WorkspaceSwitch;
use Sunrice\AiAssistant\Support\AssistantContext;
use Sunrice\AiAssistant\Tests\CustomersTestCase;
use Sunrice\AiAssistant\Tests\RacesTestCase;
use Sunrice\AiAssistant\Tests\TestCase;
use Sunrice\AiAssistant\Tests\WithoutStoreTestCase;
use Sunrice\AiAssistant\Tools\ToolRegistry;
use Sunrice\Cms\Actions\Entries\CreateEntry;
use Sunrice\Cms\Actions\Entries\PublishEntry;
use Sunrice\Cms\Models\Blueprint;
use Sunrice\Cms\Models\Collection;
use Sunrice\Cms\Models\EntryTranslation;
use Sunrice\Commerce\Catalog\Actions\ScaffoldStore;
use Sunrice\Saas\Workspaces\Role as WorkspaceRole;
use Sunrice\Saas\Workspaces\Workspace;
use Sunrice\Saas\Workspaces\Workspaces;
use Workbench\App\Customers\Site;
use Workbench\App\Models\User;

uses(TestCase::class)->in('Feature');
uses(WithoutStoreTestCase::class)->in('WithoutStore');
uses(CustomersTestCase::class)->in('Customers');
uses(RacesTestCase::class)->in('Races');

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

/** Someone with a verified address, who can be a customer. */
function person(string $name): User
{
    return User::query()->create(['name' => $name, 'email' => Str::slug($name).'@example.com', 'password' => 'secret-pass', 'email_verified_at' => now()]);
}

/** Someone who opens the panel of staff, with these permissions and no others. */
function staffMember(string ...$permissions): User
{
    app(SyncPermissions::class)->handle();

    return person('Rina')->givePermissionTo('sunrice.access', ...$permissions);
}

/** Lets someone into a workspace as the owner does: invited, and accepted. */
function admit(User $user, Workspace $workspace, WorkspaceRole $role = WorkspaceRole::Member): void
{
    $notifications = Notification::getFacadeRoot();
    Notification::fake();
    $invitation = app(Workspaces::class)->invite($workspace->owner, $workspace, $user->email, $role);
    app(Workspaces::class)->accept($user, (string) $invitation->plainToken);
    Notification::swap($notifications);
}

/** Hands a workspace over to a member: offered, and taken over. */
function transfer(Workspace $workspace, User $to): void
{
    $row = $workspace->members()->where('user_id', $to->id)->sole();
    app(Workspaces::class)->offer($workspace->owner, $workspace, $row->id);
    app(Workspaces::class)->takeOver($to, $workspace);
    $workspace->refresh();
}

function site(string $name, Workspace $workspace): Site
{
    return DB::transaction(fn (): Site => Site::query()->create(['name' => $name, 'workspace_id' => $workspace->id]));
}

/** What staff decide for one customer: a limit, or a feature (1). */
function allow(User $user, string $key, ?int $value): void
{
    DB::table('saas_overrides')->updateOrInsert(['user_id' => $user->id, 'key' => $key], ['value' => $value, 'reason' => 'A test']);
}

/** The assistant for customers as staff turned it on. */
function openForCustomers(array $instead = []): void
{
    app(CustomerSettings::class)->fill(['enabled' => true, 'tier' => 'paid', 'ceiling' => 5000, ...$instead])->save();
    app()->forgetInstance(CustomerSettings::class);
}

/** Olga, who owns a workspace where the assistant is on and their plan has it. */
function workspaceWithAssistant(string $owner = 'Olga', string $name = 'Acme', bool $others = false): Workspace
{
    $olga = User::query()->firstWhere('email', Str::slug($owner).'@example.com') ?? person($owner);
    foreach (['workspaces' => null, 'sites' => null, 'ai_assistant' => 1] as $key => $value) {
        allow($olga, $key, $value);
    }
    openForCustomers();
    $workspace = app(Workspaces::class)->create($olga, $name);
    WorkspaceSwitch::set($olga, $workspace->id, true, $others);

    return $workspace;
}

/** A conversation of somebody, with a message in laravel/ai's tables. */
function conversation(User $user, Workspace $workspace, ?array $things = null, string $text = 'Hello'): Conversation
{
    $id = (string) Str::uuid7();
    LaravelConversation::query()->create(['id' => $id, 'title' => $text]);
    ConversationMessage::query()->create(['id' => (string) Str::uuid7(), 'conversation_id' => $id, 'agent' => 'customers', 'role' => 'user', 'content' => $text,
        'attachments' => '[]', 'steps' => '[]', 'usage' => '[]', 'meta' => '[]', 'status' => 'completed']);

    return Conversation::query()->create(['id' => $id, 'user_id' => $user->id, 'workspace_id' => $workspace->id, 'things' => $things]);
}

/** A message of the signed-in customer, with its answer read to the end: [text, parts]. */
function ask(Conversation $chat, string $message = 'Which sites do I have?', array $extra = []): array
{
    $response = test()->postJson("/app/assistant/chats/{$chat->id}/messages", ['message' => $message, 'companies' => ['OpenRouter', 'Anthropic', 'OpenAI'], ...$extra])->assertOk();
    $body = $response->streamedContent();
    $parts = array_values(array_filter(array_map(fn (string $frame): mixed => json_decode(substr(trim($frame), 6), true), explode("\n\n", $body)), is_array(...)));

    return [streamedText($body), $parts];
}

/** Why an answer ended early, as the page is told. */
function stopped(array $parts): ?string
{
    return collect($parts)->firstWhere('type', 'data-stopped')['data']['why'] ?? null;
}

/** A change that the model asked for in a chat, on its card. The person of the chat is signed in from here. */
function card(Conversation $chat, array $arguments, string $tool = 'rename_site'): Card
{
    test()->actingAs(User::query()->findOrFail($chat->user_id), 'account');
    $card = Panels::run('customer', fn () => app(Cards::class)->write($chat->id, $tool, $arguments));

    return $card instanceof Card ? $card : throw new RuntimeException((string) $card->error);
}
