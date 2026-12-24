<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Models\Conversation as LaravelConversation;
use Laravel\Ai\Models\ConversationMessage;
use Sunrice\Account\Profiles\Actions\AnonymizeAccount;
use Sunrice\AiAssistant\Attachments\Attachment;
use Sunrice\AiAssistant\Customers\Conversation;
use Sunrice\Saas\Workspaces\Role;
use Sunrice\Saas\Workspaces\Workspaces;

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
    DB::table('ai_customer_confirmations')->insert(['id' => 'x', 'conversation_id' => $old->id, 'user_id' => $this->mia->id, 'workspace_id' => $this->acme->id, 'tool' => 'rename_site', 'arguments' => '{}', 'expires_at' => now()->addDay()]);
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
        if ($arrives !== null && str_starts_with($query->sql, 'select "id" from "ai_customer_conversations"')) {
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
    ($this->clean)();

    expect(Conversation::query()->whereNotNull('unreachable_since')->count())->toBe(0);
});

it('deletes the text at once when the workspace is gone, in every mode', function (bool $multiTenant) {
    conversation($this->mia, $this->acme);
    $other = workspaceWithAssistant(name: 'Other');
    conversation($other->owner, $other, text: 'stays');
    app(Workspaces::class)->delete($this->acme->owner, $this->acme);
    $this->deploy($multiTenant);
    ($this->clean)();

    expect(($this->texts)())->toBe(['stays'])->and(DB::table('ai_customer_workspaces')->pluck('workspace_id')->all())->toBe([$other->id]);
})->with(['multi-tenant' => true, 'single tenant' => false]);

it('forgets who is anonymized, in the same transaction, and keeps the numbers', function () {
    conversation($this->mia, $this->acme);
    conversation($this->acme->owner, $this->acme, text: 'of Olga');
    $request = request_($this->mia->id, $this->acme->id);
    app(Workspaces::class)->leave($this->mia, $this->acme);
    app(AnonymizeAccount::class)->handle($this->mia);

    expect(($this->texts)())->toBe(['of Olga'])->and(Conversation::query()->pluck('user_id')->all())->toBe([$this->acme->owner_id])
        ->and((array) DB::table('ai_customer_requests')->where('id', $request)->first(['user_id', 'credits']))->toEqual(['user_id' => null, 'credits' => 5]);
});

it('forgets who was anonymized or deleted while nothing listened', function (Closure $go) {
    conversation($this->mia, $this->acme);
    $request = request_($this->mia->id, $this->acme->id);
    app(Workspaces::class)->leave($this->mia, $this->acme);
    $this->deploy(multiTenant: false);
    $go($this->mia);
    expect(($this->texts)())->toHaveCount(1);
    ($this->clean)();

    expect(($this->texts)())->toBe([])->and(DB::table('ai_customer_requests')->where('id', $request)->value('user_id'))->toBeNull();
})->with(['anonymized' => fn ($mia) => app(AnonymizeAccount::class)->handle($mia), 'deleted' => fn ($mia) => $mia->delete()]);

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
