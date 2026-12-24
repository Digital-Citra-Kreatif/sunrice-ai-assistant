<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Models\Conversation as LaravelConversation;
use Laravel\Ai\Models\ConversationMessage;
use Sunrice\Account\Profiles\Actions\AnonymizeAccount;
use Sunrice\Account\Profiles\Models\Profile;
use Sunrice\AiAssistant\Attachments\Attachment;
use Sunrice\AiAssistant\Customers\Conversation;
use Sunrice\AiAssistant\Customers\CustomerSettings;
use Sunrice\AiAssistant\Customers\WorkspaceSwitch;
use Sunrice\Saas\Workspaces\Role;
use Sunrice\Saas\Workspaces\Workspaces;
use Workbench\App\Customers\PutAway;
use Workbench\App\Models\User;

beforeEach(function () {
    $this->acme = workspaceWithAssistant(others: true);
    admit($this->mia = person('Mia'), $this->acme);
    $this->clean = fn () => $this->artisan('ai-assistant:prune')->assertSuccessful();
    // The conversations whose text is there, by laravel/ai's own table.
    $this->texts = fn (): array => ConversationMessage::query()->orderBy('id')->pluck('content')->all();
});

function request_(int $user, int $workspace, array $more = []): int
{
    return DB::table('ai_customer_requests')->insertGetId(['user_id' => $user, 'owner_id' => 1, 'workspace_id' => $workspace, 'month' => now()->format('Y-m'), 'status' => 'settled', 'credits' => 5, 'created_at' => now(), ...$more]);
}

it('deletes old conversations with their messages, cards and files, and no others', function () {
    Storage::fake('local');
    $old = conversation($this->mia, $this->acme, text: 'old');
    Storage::disk('local')->put('a.txt', 'secret');
    Attachment::query()->forceCreate(['id' => (string) Str::uuid(), 'conversation_id' => $old->id, 'user_id' => $this->mia->id, 'disk' => 'local', 'path' => 'a.txt', 'name' => 'a.txt', 'extension' => 'txt', 'mime' => 'text/plain', 'size' => 6, 'created_at' => now()->subDays(91)]);
    DB::table('ai_customer_confirmations')->insert(['id' => 'x', 'conversation_id' => $old->id, 'user_id' => $this->mia->id, 'workspace_id' => $this->acme->id, 'tool' => 'rename_site', 'arguments' => '{}', 'fingerprint' => '-', 'shown' => '{}', 'expires_at' => now()->addDay()]);
    $request = request_($this->mia->id, $this->acme->id, ['conversation_id' => $old->id]);
    Conversation::query()->whereKey($old->id)->toBase()->update(['updated_at' => now()->subDays(91)]);
    conversation($this->mia, $this->acme, text: 'new');
    ConversationMessage::query()->create([...ConversationMessage::query()->first()->only(['role', 'attachments', 'steps', 'usage', 'meta', 'status']), 'id' => 'app', 'conversation_id' => 'app', 'agent' => 'of the app', 'content' => 'of the app']);

    ($this->clean)();

    expect(($this->texts)())->toEqualCanonicalizing(['new', 'of the app'])->and(LaravelConversation::query()->pluck('title')->all())->toBe(['new'])
        ->and(DB::table('ai_customer_confirmations')->count())->toBe(0)->and(Storage::disk('local')->exists('a.txt'))->toBeFalse()
        ->and(DB::table('ai_customer_requests')->where('id', $request)->value('credits'))->toEqual(5);
});

it('keeps a conversation that gets a message while the cleanup runs', function () {
    $table = Conversation::query()->whereKey(conversation($this->mia, $this->acme)->id)->toBase();
    $table->update(['updated_at' => now()->subDays(91)]);
    $arrives = function ($query) use ($table, &$arrives): void {
        if ($arrives !== null && str_starts_with(str_replace(['"', '`'], '', $query->sql), 'select id from ai_customer_conversations')) {
            $arrives = null;
            $table->update(['updated_at' => now()]);
        }
    };
    DB::listen(fn ($query) => $arrives === null ?: $arrives($query));
    ($this->clean)();

    expect($arrives)->toBeNull()->and(($this->texts)())->toHaveCount(1);
});

it('keeps conversations when staff chose to', function () {
    openForCustomers(['keepDays' => null]);
    Conversation::query()->whereKey(conversation($this->mia, $this->acme)->id)->toBase()->update(['updated_at' => now()->subYears(5)]);
    ($this->clean)();

    expect(($this->texts)())->toHaveCount(1);
});

it('waits 30 days when someone loses the workspace or a chosen thing', function (Closure $lose, ?Closure $back) {
    $site = site('One', $this->acme);
    $conversation = conversation($this->mia, $this->acme, ['sites' => [$site->id]]);
    ($this->clean)();
    expect($conversation->refresh()->unreachable_since)->toBeNull();

    $lose($this, $site);
    ($this->clean)();
    expect($since = $conversation->refresh()->unreachable_since)->not->toBeNull();
    $this->travel(29)->days();
    ($this->clean)();
    expect($conversation->refresh()->unreachable_since)->toEqual($since);

    if ($back !== null) {
        $back($this, $site);
        ($this->clean)();
        expect($conversation->refresh()->unreachable_since)->toBeNull();
    }
    $this->travel(2)->days();
    ($this->clean)();
    expect(($this->texts)())->toHaveCount($back === null ? 0 : 1);
})->with([
    'left the workspace' => [fn ($test) => app(Workspaces::class)->leave($test->mia, $test->acme), null],
    'left and came back' => [fn ($test) => app(Workspaces::class)->leave($test->mia, $test->acme), fn ($test) => admit($test->mia, $test->acme, Role::Admin)],
    'a chosen thing is in the trash' => [fn ($test, $site) => $site->delete(), null],
    'and is restored' => [fn ($test, $site) => $site->delete(), fn ($test, $site) => $site->restore()],
    'a chosen thing has moved' => [fn ($test, $site) => $site->update(['workspace_id' => workspaceWithAssistant(name: 'Other')->id]), null],
]);

it('keeps the text of someone who is locked out or has a new address, and of an owner', function () {
    conversation($this->mia, $this->acme);
    conversation($this->acme->owner, $this->acme);
    $this->mia->forceFill(['email_verified_at' => null])->save();
    Profile::query()->firstOrCreate(['user_id' => $this->mia->id]); // Not an anonymized one.
    ($this->clean)();

    expect(Conversation::query()->whereNotNull('unreachable_since')->count())->toBe(0)->and(($this->texts)())->toHaveCount(2);
});

it('looks only at the people when the tables of saas are gone', function () {
    conversation($this->mia, $this->acme);
    $lost = conversation($this->mia, $this->acme);
    $lost->update(['user_id' => 999]);
    $this->deploy(multiTenant: false, withSaas: false);
    $schema = Mockery::mock(Schema::getFacadeRoot());
    $schema->shouldReceive('hasTable')->andReturnFalse();
    Schema::swap($schema);
    ($this->clean)();

    expect(Conversation::query()->whereNotNull('unreachable_since')->pluck('id')->all())->toBe([$lost->id])->and(($this->texts)())->toHaveCount(2);
});

/** Takes rows away as a half-done restore would, those that point at others first. Returns what puts them back. */
function missing(array $tables): Closure
{
    $rows = [];
    foreach ($tables as $table => $where) {
        $rows[$table] = DB::table($table)->where($where)->get()->map(fn (object $row): array => (array) $row)->all();
        DB::table($table)->where($where)->delete();
    }

    return fn () => array_map(fn (string $table) => DB::table($table)->insert($rows[$table]), array_reverse(array_keys($rows)));
}

dataset('modes', ['multi-tenant' => [true, true], 'single tenant' => [false, true], 'without saas' => [false, false]]);

dataset('missing', [
    'half of the people' => [fn ($test): array => ['saas_members' => ['user_id' => $test->mia->id], 'users' => ['id' => $test->mia->id]], ['of Mia']],
    'all people, and what hangs on them' => [fn (): array => ['saas_members' => [], 'saas_workspaces' => [], 'saas_overrides' => [], 'users' => []], ['of Mia', 'of Olga']],
    'all workspaces' => [fn (): array => ['saas_members' => [], 'saas_workspaces' => []], ['of Mia', 'of Olga']],
]);

it('deletes nothing at once when rows are missing, and forgets it when they are back', function (Closure $which, array $lost, bool $multiTenant, bool $withSaas) {
    foreach (['of Mia' => $this->mia, 'of Olga' => $this->acme->owner] as $text => $person) {
        $chat = conversation($person, $this->acme, text: $text);
        request_($person->id, $this->acme->id);
        DB::table('ai_customer_confirmations')->insert(['id' => $text, 'conversation_id' => $chat->id, 'user_id' => $person->id, 'workspace_id' => $this->acme->id, 'tool' => 'rename_site', 'arguments' => '{}', 'fingerprint' => '-', 'shown' => '{}', 'expires_at' => now()->addDays(60)]);
    }
    $all = fn (): array => array_map(fn (string $table): array => DB::table($table)->get()->map(json_encode(...))->sort()->values()->all(),
        ['agent_conversation_messages', 'ai_customer_conversations', 'ai_customer_requests', 'ai_customer_confirmations', 'ai_customer_workspaces']);
    $before = $all();
    $this->deploy($multiTenant, $withSaas);
    $back = missing($which($this));
    ($this->clean)();

    $marked = Conversation::query()->whereNotNull('unreachable_since')->get()->map(fn (Conversation $chat): string => LaravelConversation::query()->find($chat->id)->title)->all();
    expect($marked)->toEqualCanonicalizing($lost);
    $this->travel(29)->days();
    ($this->clean)();
    expect(($this->texts)())->toEqualCanonicalizing(['of Mia', 'of Olga']);

    $back();
    ($this->clean)();
    $this->travel(20)->days();
    ($this->clean)();
    expect($all())->toEqual($before);
})->with('missing')->with('modes');

it('deletes the text when a row was missing for 30 days', function (Closure $which, array $lost, bool $multiTenant, bool $withSaas) {
    conversation($this->mia, $this->acme, text: 'of Mia');
    conversation($this->acme->owner, $this->acme, text: 'of Olga');
    $this->deploy($multiTenant, $withSaas);
    missing($which($this));
    ($this->clean)();
    $this->travel(31)->days();
    ($this->clean)();

    expect(($this->texts)())->toEqualCanonicalizing(array_values(array_diff(['of Mia', 'of Olga'], $lost)));
})->with('missing')->with('modes');

it('waits 30 days after a workspace is deleted', function () {
    conversation($this->mia, $this->acme);
    $other = workspaceWithAssistant(name: 'Other');
    conversation($other->owner, $other, text: 'stays');
    app(Workspaces::class)->delete($this->acme->owner, $this->acme);
    ($this->clean)();
    expect(($this->texts)())->toHaveCount(2);
    $this->travel(31)->days();
    ($this->clean)();

    expect(($this->texts)())->toBe(['stays']);
});

it('keeps the switch of a workspace that is missing, and not one of an owner before', function () {
    $back = missing(['saas_members' => [], 'saas_workspaces' => []]);
    ($this->clean)();
    $back();
    expect(WorkspaceSwitch::of($this->acme)->isOnFor($this->acme))->toBeTrue();

    DB::table('saas_workspaces')->where('id', $this->acme->id)->update(['owner_id' => $this->mia->id]);
    ($this->clean)();
    expect(DB::table('ai_customer_workspaces')->count())->toBe(0);
});

it('deletes nothing for its age while the settings are missing', function () {
    openForCustomers(['keepDays' => null]);
    Conversation::query()->whereKey(conversation($this->mia, $this->acme)->id)->toBase()->update(['updated_at' => now()->subYears(5)]);
    $back = missing(['sunrice_settings' => []]);
    Cache::flush();
    ($this->clean)();
    app(CustomerSettings::class); // Remembers that there are none.
    $back();
    ($this->clean)();

    expect(($this->texts)())->toHaveCount(1);
});

it('forgets who is anonymized, in the same transaction, and keeps the numbers', function () {
    conversation($this->mia, $this->acme);
    conversation($this->acme->owner, $this->acme, text: 'of Olga');
    $request = request_($this->mia->id, $this->acme->id);
    app(Workspaces::class)->leave($this->mia, $this->acme);
    app(AnonymizeAccount::class)->handle($this->mia);

    expect(($this->texts)())->toBe(['of Olga'])->and(Conversation::query()->pluck('user_id')->all())->toBe([$this->acme->owner_id])
        ->and((array) DB::table('ai_customer_requests')->where('id', $request)->first(['user_id', 'credits']))->toEqual(['user_id' => null, 'credits' => 5]);
});

it('forgets who was anonymized while nothing listened', function () {
    conversation($this->mia, $this->acme);
    $request = request_($this->mia->id, $this->acme->id);
    app(Workspaces::class)->leave($this->mia, $this->acme);
    $this->deploy(multiTenant: false);
    app(AnonymizeAccount::class)->handle($this->mia);
    expect(($this->texts)())->toHaveCount(1);
    ($this->clean)();

    expect(($this->texts)())->toBe([])->and(DB::table('ai_customer_requests')->where('id', $request)->value('user_id'))->toBeNull();
});

it('forgets an account at once when it is deleted through its model, and not when that is undone', function (Closure $as) {
    conversation($this->mia, $this->acme);
    conversation($this->acme->owner, $this->acme, text: 'of Olga');
    $request = request_($this->mia->id, $this->acme->id);
    try {
        DB::transaction(function () use ($as) {
            $as($this->mia);
            throw new RuntimeException;
        });
    } catch (RuntimeException) {
    }
    expect(($this->texts)())->toHaveCount(2);
    $as(User::query()->find($this->mia->id));

    expect(($this->texts)())->toBe(['of Olga'])->and(DB::table('ai_customer_requests')->where('id', $request)->first())->user_id->toBeNull()->credits->toEqual(5);
})->with(['the model of the panel' => [fn ($mia) => $mia->delete()], 'one that extends it' => [fn ($mia) => PutAway::query()->withTrashed()->find($mia->id)->forceDelete()]]);

it('keeps everything of someone who is only put away', function (bool $multiTenant) {
    conversation($this->mia, $this->acme);
    $request = request_($this->mia->id, $this->acme->id);
    config(['auth.providers.users.model' => PutAway::class]);
    PutAway::query()->find($this->mia->id)->delete();
    $this->deploy($multiTenant);
    config(['auth.providers.users.model' => PutAway::class]);
    expect(PutAway::query()->find($this->mia->id))->toBeNull();
    ($this->clean)();
    $this->travel(31)->days();
    ($this->clean)();

    expect(($this->texts)())->toHaveCount(1)->and(Conversation::query()->whereNotNull('unreachable_since')->count())->toBe(0)
        ->and(DB::table('ai_customer_requests')->where('id', $request)->value('user_id'))->toEqual($this->mia->id);
})->with(['multi-tenant' => true, 'single tenant' => false]);

it('keeps numbers for 24 months', function () {
    foreach ([24, 25] as $months) {
        $month = now()->startOfMonth()->subMonths($months)->format('Y-m');
        request_($this->mia->id, $this->acme->id, ['month' => $month]);
        DB::table('ai_customer_usage')->insert(['owner_id' => 1, 'month' => $month, 'used' => 5]);
    }
    ($this->clean)();
    $kept = [now()->startOfMonth()->subMonths(24)->format('Y-m')];

    expect(DB::table('ai_customer_requests')->pluck('month')->all())->toBe($kept)->and(DB::table('ai_customer_usage')->pluck('month')->all())->toBe($kept);
});
