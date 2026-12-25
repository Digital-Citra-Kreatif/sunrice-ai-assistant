<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Sunrice\Admin\Activity\Activity;
use Sunrice\Admin\Panels;
use Sunrice\AiAssistant\Customers\Changes\Card;
use Sunrice\AiAssistant\Customers\Changes\Cards;
use Sunrice\AiAssistant\Customers\Changes\Change;
use Sunrice\AiAssistant\Customers\Changes\Status;
use Sunrice\AiAssistant\Customers\Cleanup;
use Sunrice\AiAssistant\Customers\Conversation;
use Sunrice\Saas\Workspaces\Role;
use Sunrice\Saas\Workspaces\Workspace;
use Sunrice\Saas\Workspaces\Workspaces;
use Workbench\App\Customers\Site;
use Workbench\App\Customers\Tools\RenameSite;
use Workbench\App\Models\User;

/* The change of a tool in the transaction of its card, with the locks of sunrice/saas: people, workspace, record. */
beforeEach(function () {
    RenameSite::$then = null;
    $this->a = workspaceWithAssistant(others: true);
    $this->olga = $this->a->owner;
    $this->mia = person('Mia');
    admit($this->mia, $this->a, Role::Admin);
    $this->shop = site('Shop', $this->a);
});

afterEach(fn () => RenameSite::$then = RenameSite::$says = null);

function cardOf(User $user, Site $site, string $name = 'Store'): Card
{
    return card(conversation($user, $site->workspace), ['id' => $site->id, 'name' => $name]);
}

function press(User $user, Card $card): string
{
    test()->actingAs($user, 'account');

    return Panels::run('customer', fn (): string => app(Cards::class)->confirm($user, $card)->now()->value);
}

it('takes no card of a tool that ends the transaction while it describes', function (Closure $end) {
    $card = cardOf($this->mia, $this->shop);
    RenameSite::$says = function (Site $site, string $name) use ($end): Change {
        $end($site);

        return Change::of(__('Rename this site?'), $site)->value(__('Name'), 'Shop', $name);
    };
    try {
        expect(press($this->mia, $card))->toBe('refused')
            ->and(fn () => cardOf($this->mia, $this->shop, 'Other'))->toThrow(RuntimeException::class, 'That did not work.');
    } finally {
        RenameSite::$says = null;
        Schema::dropIfExists('made_by_a_tool');
    }

    // The database has ended it, so the connection has to be as good as new.
    expect(DB::transactionLevel())->toBe(0)->and(DB::connection()->getPdo()->inTransaction())->toBeFalse()
        ->and($this->shop->refresh()->name)->toBe('Shop')->and(press($this->mia, cardOf($this->mia, $this->shop)))->toBe('done');
})->with([
    'it commits all of them' => [function () {
        while (DB::transactionLevel() > 0) {
            DB::commit();
        }
    }],
    'it makes a table' => [fn () => DB::statement('create table made_by_a_tool (id int)')],
    'raw, and chains the next one' => [fn () => DB::unprepared('COMMIT AND CHAIN')],
    'raw, by beginning another one' => [fn () => DB::unprepared('START TRANSACTION')],
    'past Laravel' => [function () {
        DB::connection()->getPdo()->commit();
        DB::connection()->getPdo()->beginTransaction();
    }],
    'it makes a table, and begins another one' => [function () {
        DB::statement('create table made_by_a_tool (id int)');
        DB::connection()->getPdo()->beginTransaction();
    }],
    'its connection is lost' => [function () {
        DB::connection()->getPdo()->exec('set session wait_timeout = 1');
        sleep(2);
    }],
]);

it('takes no card either when the tool begins as many as it ended', function () {
    RenameSite::$says = function (Site $site, string $name): Change {
        $level = DB::transactionLevel();
        while (DB::transactionLevel() > 0) {
            DB::commit();
        }
        while (DB::transactionLevel() < $level) {
            DB::beginTransaction();
        }

        return Change::of(__('Rename this site?'), $site)->value(__('Name'), 'Shop', $name);
    };
    expect(fn () => cardOf($this->mia, $this->shop))->toThrow(RuntimeException::class, 'That did not work.');
    $says = RenameSite::$says;
    RenameSite::$says = null;
    $card = cardOf($this->mia, $this->shop);
    RenameSite::$says = $says;

    expect(press($this->mia, $card))->toBe('refused')->and($this->shop->refresh()->name)->toBe('Shop')->and(DB::transactionLevel())->toBe(0);
    RenameSite::$says = null;
});

it('makes one change of twelve presses at once', function () {
    $card = cardOf($this->mia, $this->shop);
    RenameSite::$then = fn () => usleep(200_000);

    $results = $this->race(array_fill(0, 12, fn (): string => press($this->mia, $card)));

    expect(array_diff($results, ['done', 'running']))->toBe([])->and($results)->toContain('done')
        ->and($this->shop->refresh()->name)->toBe('Store')->and($card->refresh()->status)->toBe(Status::Done)
        ->and(Activity::query()->where('action', 'rename_site')->count())->toBe(1);
});

it('saves nothing when its process is killed halfway, says that nobody knows, and never runs again', function () {
    $card = cardOf($this->mia, $this->shop);
    RenameSite::$then = fn () => posix_kill(posix_getpid(), SIGKILL);

    expect($this->race([fn (): string => press($this->mia, $card)]))->toBe([null]);
    RenameSite::$then = null;
    expect($this->shop->refresh()->name)->toBe('Shop')->and($card->refresh()->now())->toBe(Status::Running)
        ->and($this->race(array_fill(0, 3, fn (): string => press($this->mia, $card))))->toBe(['running', 'running', 'running']);
    $this->travel(3)->minutes();
    expect($card->refresh()->now())->toBe(Status::Unknown)->and(press($this->mia, $card))->toBe('unknown')
        ->and($this->shop->refresh()->name)->toBe('Shop')->and(Activity::query()->where('action', 'rename_site')->count())->toBe(0);
});

it('never locks itself out among everything else that happens in a workspace', function () {
    $sites = array_map(fn (int $i): Site => site("Site {$i}", $this->a), range(1, 8));
    $cards = array_map(fn (Site $site, int $i): Card => cardOf($i % 2 ? $this->mia : $this->olga, $site, "New {$i}"), $sites, array_keys($sites));
    $member = $this->a->members()->where('user_id', $this->mia->id)->sole();
    $runs = array_map(fn (Card $card): Closure => fn (): string => press(User::query()->findOrFail($card->user_id), $card), $cards);
    // The screens of saas: a new site, a role that is given again, and a restore, which locks people, workspace and record.
    for ($i = 0; $i < 4; $i++) {
        $runs[] = fn (): string => site("More {$i}", $this->a)->name;
        $runs[] = function () use ($member, $i): string {
            app(Workspaces::class)->changeRole($this->olga, $this->a, $member->id, $i % 2 ? Role::Admin : Role::Member);

            return 'role';
        };
        $runs[] = function () use ($sites, $i): string {
            DB::transaction(function () use ($sites, $i): void {
                User::query()->whereKey($this->olga->id)->lockForUpdate()->sole();
                Workspace::query()->whereKey($this->a->id)->lockForUpdate()->sole();
                usleep(20_000);
                Site::query()->whereKey($sites[$i + 4]->id)->lockForUpdate()->sole()->touch();
            }, 1);

            return 'restored';
        };
    }

    $results = $this->race($runs);

    expect(implode(' ', array_filter($results, fn (string $result): bool => str_contains($result, 'SQLSTATE'))))->toBe('');
    foreach ($cards as $i => $card) {
        expect($results[$i])->toBeIn(['done', 'changed', 'refused'])->and($sites[$i]->refresh()->name)->toBe($results[$i] === 'done' ? "New {$i}" : 'Site '.($i + 1))
            ->and($card->refresh()->said)->not->toBe('That did not work.');
    }
});

it('is done or refused, and never half, when the role is taken away at that moment', function () {
    for ($round = 0; $round < 6; $round++) {
        $site = site("Site {$round}", $this->a);
        $card = cardOf($this->mia, $site);
        $member = $this->a->members()->where('user_id', $this->mia->id)->sole();
        [$result] = $this->race([fn (): string => press($this->mia, $card), fn () => app(Workspaces::class)->remove($this->olga, $this->a, $member->id)]);

        expect($result)->toBeIn(['done', 'refused'])->and($site->refresh()->name)->toBe($result === 'done' ? 'Store' : "Site {$round}");
        admit($this->mia, $this->a, Role::Admin);
    }
});

it('never writes over what somebody else saves at that moment', function () {
    foreach (range(1, 6) as $round) {
        $site = site('Shop', $this->a);
        $card = cardOf($this->mia, $site);
        [$result] = $this->race([fn (): string => press($this->mia, $card), fn () => Site::query()->whereKey($site->id)->where('name', 'Shop')->update(['name' => 'Theirs'])]);

        expect($result)->toBeIn(['done', 'changed'])->and($site->refresh()->name)->toBe($result === 'done' ? 'Store' : 'Theirs');
    }
});

it('waits for what somebody else is saving, and looks at how it is then', function (Closure $save, string $status) {
    $card = cardOf($this->mia, $this->shop);
    [$result] = $this->race([function () use ($card): string {
        usleep(150_000);

        return press($this->mia, $card);
    }, fn () => DB::transaction(function () use ($save): void {
        $save($this);
        usleep(500_000);
    })]);

    expect($result)->toBe($status)->and($this->shop->refresh()->name)->not->toBe('Store');
})->with([
    'the record' => [fn ($test) => Site::query()->whereKey($test->shop->id)->toBase()->update(['name' => 'Theirs']), 'changed'],
    'the workspace, put out of use' => [fn ($test) => DB::table('saas_workspaces')->where('id', $test->a->id)->update(['inactive_reason' => 'staff']), 'refused'],
    'the person, put out' => [function ($test) {
        User::query()->whereKey([$test->olga->id, $test->mia->id])->orderBy('id')->lockForUpdate()->get();
        DB::table('saas_members')->where('user_id', $test->mia->id)->delete();
    }, 'refused'],
]);

it('leaves no change behind of a chat that is deleted at that moment', function () {
    $card = cardOf($this->mia, $this->shop);
    RenameSite::$then = fn () => usleep(300_000);
    $this->race([fn (): ?string => press($this->mia, $card), function () use ($card): void {
        usleep(100_000);
        app(Cleanup::class)->delete(Conversation::query()->whereKey($card->conversation_id));
    }]);

    expect(Card::query()->count())->toBe(0)->and($this->shop->refresh()->name)->toBe('Shop');
});
