<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Mcp\Response;
use Spatie\Permission\Models\Role as SpatieRole;
use Sunrice\Account\AccountServiceProvider;
use Sunrice\Account\Profiles\Models\Profile;
use Sunrice\Admin\Activity\Activity;
use Sunrice\Admin\Exceptions\PanelMisconfigured;
use Sunrice\Admin\Panel;
use Sunrice\Admin\Panels;
use Sunrice\Admin\Settings\SettingsStore;
use Sunrice\Admin\Users\Impersonation;
use Sunrice\AiAssistant\Customers\Changes\Card;
use Sunrice\AiAssistant\Customers\Conversation;
use Sunrice\AiAssistant\Customers\CustomerAssistantPlugin;
use Sunrice\AiAssistant\Customers\CustomerSettings;
use Sunrice\AiAssistant\Customers\Refusal;
use Sunrice\AiAssistant\Customers\Refused;
use Sunrice\AiAssistant\Customers\ScopedCall;
use Sunrice\AiAssistant\Tools\BridgeResult;
use Sunrice\Saas\Billing\Invoice;
use Sunrice\Saas\Billing\Payment;
use Sunrice\Saas\Limits\AccessSettings;
use Sunrice\Saas\Limits\Override;
use Sunrice\Saas\Plans\Product;
use Sunrice\Saas\Plans\Subscription;
use Sunrice\Saas\Workspaces\Member;
use Sunrice\Saas\Workspaces\Role;
use Sunrice\Saas\Workspaces\Workspace;
use Sunrice\Saas\Workspaces\Workspaces;
use Symfony\Component\Finder\Finder;
use Workbench\App\Customers\Site;
use Workbench\App\Customers\SiteResource;
use Workbench\App\Customers\Tools\Careless;
use Workbench\App\Customers\Tools\RenameSite;
use Workbench\App\Models\User;

/*
 * Olga owns A (Acme) and B (Bakery). Mia is a member of both, and has a
 * conversation in A. Both have a site named "Shop".
 */
beforeEach(function () {
    $this->a = workspaceWithAssistant(others: true);
    $this->b = workspaceWithAssistant(name: 'Bakery', others: true);
    $this->olga = $this->a->owner;
    $this->mia = person('Mia');
    admit($this->mia, $this->a);
    admit($this->mia, $this->b);
    $this->shop = site('Shop', $this->a);
    $this->blog = site('Blog', $this->a);
    $this->theirs = site('Shop', $this->b);
    $this->chat = conversation($this->mia, $this->a);
    $this->actingAs($this->mia, 'account');
    Careless::$does = null;
});

final class Customer extends Model
{
    protected $table = 'users';
}

final class OwnProfile extends Profile {}

final class Anything extends Model
{
    public static string $at = '';

    public function getTable(): string
    {
        return self::$at;
    }
}

class_alias(get_class(new class extends Model {}), 'Sunrice\\Tickets\\Ticket');

/** One call as the model would ask for it. */
function call(string $tool, array $arguments = [], ?Conversation $chat = null, bool $confirmed = false): BridgeResult
{
    return Panels::run('customer', fn (): BridgeResult => app(ScopedCall::class)->run(($chat ?? test()->chat)->id, $tool, $arguments, $confirmed));
}

function refusal(?Conversation $chat = null): ?Refusal
{
    try {
        call('list_sites', chat: $chat);
    } catch (Refused $e) {
        return $e->why;
    }

    return null;
}

/** What another process saved: the settings that this request remembers stay as they were. */
function elsewhere(string $settings, array $values): void
{
    $now = [...app($settings)->toArray(), ...$values];
    DB::table('sunrice_settings')->updateOrInsert(['key' => $settings::key()], ['values' => json_encode($now), 'created_at' => now(), 'updated_at' => now()]);
    Cache::forget(SettingsStore::CACHE_KEY);
}

it('asks each of the eight questions again at every call', function (Refusal $why, Closure $no) {
    expect(call('list_sites')->data)->toHaveCount(2);
    $no($this);

    expect(refusal())->toBe($why)->and($why->message())->not->toBe('');
})->with([
    '1. the setup' => [Refusal::Setup, fn () => config(['ai-assistant.enabled' => false])],
    '2. the switch of staff' => [Refusal::App, fn () => elsewhere(CustomerSettings::class, ['enabled' => false])],
    '2. the model' => [Refusal::App, fn () => elsewhere(CustomerSettings::class, ['tier' => null])],
    '3. the plan' => [Refusal::Plan, fn ($test) => allow($test->olga, 'ai_assistant', 0)],
    '3. the feature, taken from everyone' => [Refusal::Plan, fn () => elsewhere(AccessSettings::class, ['disabledFeatures' => ['ai_assistant']])],
    '4. the switch of the workspace' => [Refusal::Workspace, fn ($test) => DB::table('ai_customer_workspaces')->where('workspace_id', $test->a->id)->update(['enabled_by' => null])],
    '4. turned on by an owner before' => [Refusal::Workspace, function ($test) {
        admit($ada = person('Ada'), $test->a);
        foreach (['ai_assistant' => 1, 'workspaces' => null, 'sites' => null] as $key => $value) {
            allow($ada, $key, $value);
        }
        transfer($test->a, $ada);
    }],
    '5. the switch for others' => [Refusal::Others, fn ($test) => DB::table('ai_customer_workspaces')->where('workspace_id', $test->a->id)->update(['others' => false])],
    '6. the role' => [Refusal::Role, fn ($test) => app(Workspaces::class)->leave($test->mia, $test->a)],
    '6. an account that is locked' => [Refusal::Role, fn ($test) => DB::table('sunrice_account_security')->insert(['user_id' => (string) $test->mia->id, 'locked_at' => now()])],
    '6. an address that isn\'t verified' => [Refusal::Role, fn ($test) => DB::table('users')->where('id', $test->mia->id)->update(['email_verified_at' => null])],
    '6. a workspace that isn\'t in use' => [Refusal::Role, fn ($test) => DB::table('saas_workspaces')->where('id', $test->a->id)->update(['inactive_reason' => 'staff'])],
    '7. a chosen thing in the trash' => [Refusal::Things, function ($test) {
        $test->chat->update(['things' => ['sites' => [$test->shop->id, $test->blog->id]]]);
        expect(call('list_sites')->data)->toHaveCount(2);
        $test->shop->delete();
    }],
    '7. a chosen thing that moved' => [Refusal::Things, function ($test) {
        $test->chat->update(['things' => ['sites' => [$test->shop->id]]]);
        DB::table('sites')->where('id', $test->shop->id)->update(['workspace_id' => $test->b->id]);
    }],
    '7. nothing chosen, which isn\'t everything' => [Refusal::Things, fn ($test) => $test->chat->update(['things' => []])],
    '7. a type without ids' => [Refusal::Things, fn ($test) => $test->chat->update(['things' => ['sites' => []]])],
    '7. a type that isn\'t there' => [Refusal::Things, fn ($test) => $test->chat->update(['things' => ['pages' => [1]]])],
    '8. someone else at the keys' => [Refusal::Impersonated, function ($test) {
        superAdmin();
        $test->mia->givePermissionTo('sunrice.access'); // Only staff can be impersonated.
        $test->post("/admin/users/{$test->mia->id}/actions/impersonate")->assertSessionHasNoErrors();
        expect(app(Impersonation::class)->active())->toBeTrue();
        $test->actingAs($test->mia, 'account');
    }],
]);

it('is for the owner without the switch for others', function () {
    DB::table('ai_customer_workspaces')->update(['others' => false]);
    expect(refusal())->toBe(Refusal::Others);

    $this->actingAs($this->olga, 'account');
    expect(refusal(conversation($this->olga, $this->a)))->toBeNull();
});

it('is for nobody else\'s conversation, and says no more than for one that never was', function () {
    $this->actingAs($this->olga, 'account');
    $never = new Conversation(['id' => 'never']);

    expect(refusal())->toBe(Refusal::NotFound)->and(refusal($never))->toBe(Refusal::NotFound);
    auth('account')->logout();
    expect(refusal())->toBe(Refusal::NotFound);
});

it('runs nowhere but in the panel of customers', function () {
    expect(fn () => app(ScopedCall::class)->run($this->chat->id, 'list_sites', []))->toThrow(fn (Refused $e) => expect($e->why)->toBe(Refusal::NotFound));
});

it('tells someone who was removed nothing about the plan or the switches', function () {
    app(Workspaces::class)->leave($this->mia, $this->a);
    allow($this->olga, 'ai_assistant', 0);
    DB::table('ai_customer_workspaces')->delete();

    expect(refusal())->toBe(Refusal::Role);
});

it('reaches the workspace of the conversation and nothing of the other one', function () {
    expect(array_column(call('list_sites')->data, 'id'))->toBe([$this->shop->id, $this->blog->id]);

    $never = call('rename_site', ['id' => 999, 'name' => 'Mine'], confirmed: true);
    expect($never->ok)->toBeFalse()
        ->and(call('rename_site', ['id' => $this->theirs->id, 'name' => 'Mine'], confirmed: true))->toEqual($never)
        ->and($this->theirs->refresh()->name)->toBe('Shop')
        ->and(call('create_site', ['name' => 'New', 'workspace_id' => $this->b->id], confirmed: true)->ok)->toBeFalse()
        ->and(Site::query()->count())->toBe(3);
});

it('reaches only the chosen things, and adds none', function () {
    $chat = conversation($this->mia, $this->a, ['sites' => [$this->shop->id]]);
    admit(person('Ada'), $this->a, Role::Admin);
    $ada = User::query()->firstWhere('name', 'Ada');
    $hers = conversation($ada, $this->a, ['sites' => [$this->shop->id]]);

    expect(array_column(call('list_sites', chat: $chat)->data, 'id'))->toBe([$this->shop->id])
        ->and(call('rename_site', ['id' => $this->blog->id, 'name' => 'Mine'], $chat, true)->ok)->toBeFalse()
        ->and(call('rename_site', ['id' => $this->shop->id, 'name' => 'Store'], $chat, true)->ok)->toBeTrue();
    $this->actingAs($ada, 'account');
    expect(call('create_site', ['name' => 'New', 'workspace_id' => $this->a->id], $hers, true)->ok)->toBeFalse()
        ->and(call('create_site', ['name' => 'New', 'workspace_id' => $this->a->id], conversation($ada, $this->a), true)->ok)->toBeTrue();
});

it('takes nothing about its scope from the call', function () {
    $seen = array_column(call('list_sites', ['workspace_id' => $this->b->id, 'conversation' => 'x', 'things' => null])->data, 'id');

    expect($seen)->toBe([$this->shop->id, $this->blog->id]);
});

it('changes nothing without a confirmation, and logs a change as one of the assistant', function () {
    expect(call('rename_site', ['id' => $this->shop->id, 'name' => 'Store'])->ok)->toBeFalse()->and($this->shop->refresh()->name)->toBe('Shop');

    call('rename_site', ['id' => $this->shop->id, 'name' => 'Store'], confirmed: true);
    expect($this->shop->refresh()->name)->toBe('Store')
        ->and(Activity::query()->latest('id')->first())->action->toBe('rename_site')->source->toBe('ai')->via->toBe('AI assistant')->user_name->toBe('Mia');
});

it('has the tools of the panel, without those the app left out', function () {
    expect(array_keys(Panels::run('customer', ScopedCall::tools(...))))->toBe(['list_sites', 'create_site', 'rename_site', 'trash_site', 'careless'])
        ->and(call('left_out')->ok)->toBeFalse()->and(call('archive_site', ['id' => $this->shop->id], confirmed: true)->ok)->toBeFalse()->and(call('nope')->ok)->toBeFalse();
});

it('offers nothing about what the platform keeps, also to read, and all that an app or package has for customers', function (string $model, bool $isOffered) {
    $property = new ReflectionProperty(SiteResource::class, 'model');
    $property->setValue(null, $model);
    try {
        $answers = array_map(fn (string $tool): bool => ScopedCall::isOffered(app($tool)), [Careless::class, RenameSite::class]);
    } finally {
        $property->setValue(null, Site::class);
    }

    expect($answers)->toBe([$isOffered, $isOffered]);
})->with([
    'invoices' => [Invoice::class, false],
    'payments' => [Payment::class, false],
    'members' => [Member::class, false],
    'workspaces' => [Workspace::class, false],
    'plans' => [Product::class, false],
    'subscriptions' => [Subscription::class, false],
    'overrides' => [Override::class, false],
    'profiles' => [Profile::class, false],
    'accounts' => [User::class, false],
    'the activity log' => [Activity::class, false],
    'roles' => [SpatieRole::class, false],
    'chats' => [Conversation::class, false],
    'cards' => [Card::class, false],
    'messages' => [ConversationMessage::class, false],
    'the table of the accounts under another name' => [Customer::class, false],
    'a profile that the app made its own' => [OwnProfile::class, false],
    'an entity of the app' => [Site::class, true],
    'an entity of another package of ours' => ['Sunrice\\Tickets\\Ticket', true],
]);

it('offers nothing on a table of the platform either, however it is written', function (string $table, bool $isOffered) {
    Anything::$at = $table;
    $property = new ReflectionProperty(SiteResource::class, 'model');
    $property->setValue(null, Anything::class);
    try {
        $answers = array_map(fn (string $tool): bool => ScopedCall::isOffered(app($tool)), [Careless::class, RenameSite::class]);
    } finally {
        $property->setValue(null, Site::class);
    }

    expect($answers)->toBe([$isOffered, $isOffered]);
})->with([
    ...array_map(fn (string $table): array => [$table, false], ['saas_members', 'saas_invoices', 'account_login_codes', 'sunrice_activity', 'ai_customer_usage', 'ai_assistant_requests', 'agent_conversations',
        'agent_conversation_messages', 'roles', 'model_has_roles', 'sessions', 'password_reset_tokens', 'main.users', 'users as u', 'USERS', '"main"."users"', '`saas_payments`', '  Main.SaaS_Members  AS m']),
    ...array_map(fn (string $table): array => [$table, true], ['sites', 'invoices', 'account_entries', 'members', 'agents', 'tickets', 'user_notes', 'saasy_things']),
]);

it('knows every table of the accounts package', function () {
    $files = glob(dirname((string) (new ReflectionClass(AccountServiceProvider::class))->getFileName(), 2).'/database/migrations/*.php');
    preg_match_all("/Schema::create\('(\w+)'/", implode('', array_map(file_get_contents(...), $files)), $made);

    expect($made[1])->not->toBe([])->and(array_diff($made[1], (new ReflectionClassConstant(ScopedCall::class, 'TABLES'))->getValue()))->toBe([]);
});

it('says so when the app leaves out a tool that isn\'t there', function () {
    expect(fn () => CustomerAssistantPlugin::make()->except('list_site')->boot(Panels::get('customer')))->toThrow(PanelMisconfigured::class, 'list_site');
});

it('stops a tool that loads a record from outside', function (Closure $does) {
    Careless::$does = fn () => $does($this);
    Log::spy();

    $answer = call('careless');
    expect($answer)->toEqual(BridgeResult::failed('That did not work.'));
    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message): bool => str_contains($message, 'careless') && str_contains($message, 'OutsideScope') && ! str_contains($message, 'Shop'));
})->with([
    'found by its id' => fn ($test) => Site::find($test->theirs->id)->name,
    'in a list' => fn () => Site::all()->pluck('name'),
    'through a relation' => fn ($test) => $test->b->newQuery()->find($test->b->id)->hasMany(Site::class)->get()->pluck('name'),
    'without its workspace' => fn ($test) => Site::query()->whereKey($test->theirs->id)->first(['id', 'name'])->name,
    'without its id' => fn ($test) => Site::query()->whereKey($test->theirs->id)->first(['name', 'workspace_id'])->name,
    'and hides it' => function ($test) {
        try {
            Site::find($test->theirs->id);
        } catch (Throwable) {
        }

        return DB::table('sites')->where('id', $test->theirs->id)->value('name');
    },
]);

it('stops a tool that loads a thing of the workspace that wasn\'t chosen', function () {
    Careless::$does = fn () => Site::find($this->blog->id)->name;

    expect(call('careless')->data)->toBe('Blog')
        ->and(call('careless', chat: conversation($this->mia, $this->a, ['sites' => [$this->shop->id]]))->ok)->toBeFalse();
});

it('lets a tool load a record of the conversation, also a part of it', function () {
    Careless::$does = fn () => [Site::find($this->shop->id)->name, Site::query()->whereKey($this->blog->id)->first(['id', 'name'])->name];

    expect(call('careless')->data)->toBe(['Shop', 'Blog']);
});

it('leaves no scope and no guard behind, also after an error', function (?Closure $does) {
    Careless::$does = $does;
    call('careless');

    expect(Site::all())->toHaveCount(3)
        ->and(refusal(conversation($this->mia, $this->b)))->toBeNull()
        ->and(array_column(call('list_sites', chat: conversation($this->mia, $this->b))->data, 'id'))->toBe([$this->theirs->id]);
})->with(['nothing' => null, 'an error' => fn () => throw new RuntimeException, 'outside' => fn () => Site::all()]);

it('writes no text of a customer into a log', function () {
    $file = tempnam(sys_get_temp_dir(), 'log');
    config(['logging.channels.marked' => ['driver' => 'single', 'path' => $file], 'logging.default' => 'marked']);
    $marker = 'marker-7f3a';
    $chat = conversation($this->mia, $this->a, text: "A message {$marker}");
    $this->shop->update(['name' => "Record {$marker}"]);
    foreach ([
        fn () => throw new RuntimeException("Error {$marker}"),
        fn () => DB::table('nope')->where('name', $marker)->get(),
        fn () => Response::error("Told {$marker}"),
        fn () => Site::query()->where('name', 'like', "%{$marker}")->get(),
        fn () => DB::table('sites')->pluck('name'),
    ] as $does) {
        Careless::$does = $does;
        $answers[] = call('careless', ['text' => $marker], $chat);
    }
    call('rename_site', ['id' => $this->blog->id, 'name' => ['no', $marker]], $chat, confirmed: true);
    Site::query()->whereKey($this->shop->id)->update(['name' => 'Shop']); // The log of activity has the title of what was changed, as for any change.
    call('rename_site', ['id' => $this->shop->id, 'name' => "New {$marker}"], $chat, confirmed: true);

    expect($answers[0])->toEqual(BridgeResult::failed('That did not work.'))->and($answers[1])->toEqual($answers[0]); // The model doesn't get them either.
    $log = (string) file_get_contents($file);
    unlink($file);
    expect($log)->toContain('RuntimeException')->toContain('QueryException')->not->toContain($marker)
        ->and(json_encode(DB::table('ai_customer_requests')->get()))->not->toContain($marker)
        ->and(json_encode(DB::table('ai_assistant_requests')->get()))->not->toContain($marker)
        ->and((string) json_encode(Activity::query()->where('action', '!=', 'rename_site')->get()))->not->toContain($marker);
});

it('is the only one that calls a tool', function () {
    $root = dirname(__DIR__, 2).'/src';
    $callers = [];
    foreach (Finder::create()->files()->in($root)->name('*.php') as $file) {
        $code = php_strip_whitespace($file->getPathname());
        // A settings page is saved by an action of the panel, with a method of the same name.
        $code = str_replace('$save->handle(', '', $code);
        if (preg_match('/->handle\(|[\'"]handle[\'"]|::handle\(|callTool|->call\(/', $code) === 1) {
            $callers[] = str_replace($root.'/', '', $file->getPathname());
        }
    }
    sort($callers);

    // The others are the assistant of staff. It has no route in the panel of customers.
    expect(array_values(array_filter($callers, fn (string $file): bool => str_starts_with($file, 'Customers/'))))->toBe(['Customers/ScopedCall.php'])
        ->and($callers)->toContain('Tools/McpBridge.php');
    foreach (Finder::create()->files()->in("{$root}/Customers")->name('*.php') as $file) {
        expect(preg_match('/McpRegistry|ToolRegistry|new McpBridge|app\(McpBridge|McpBridge \$/', $file->getContents()))->toBe(0, $file->getFilename());
    }
});
