<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Sunrice\AiAssistant\Customers\Conversation;
use Sunrice\AiAssistant\Customers\CreditLedger;
use Sunrice\AiAssistant\Customers\OutOfCredits;

/**
 * Steps until there is nothing left: held, and settled for as much or less.
 *
 * @return array{steps: int, used: int, highest: array<int, int>} the highest used and held that it saw, by owner and 0 for all
 */
function steps(Conversation $chat, int $owner): array
{
    $ledger = app(CreditLedger::class);
    [$steps, $used, $highest] = [0, 0, [$owner => 0, 0 => 0]];
    while (true) {
        try {
            $hold = $ledger->hold($chat, 10);
        } catch (OutOfCredits) {
            return ['steps' => $steps, 'used' => $used, 'highest' => $highest];
        }
        foreach (DB::table('ai_customer_usage')->get() as $row) {
            isset($highest[$row->owner_id]) && $highest[$row->owner_id] = max($highest[$row->owner_id], $row->used + $row->held);
        }
        $credits = random_int(5, 10);
        $ledger->settle($hold, 'openrouter', 'some/model', $credits * 1000, 0);
        [$steps, $used] = [$steps + 1, $used + $credits];
    }
}

it('never gives more than an amount of 1,000 or the ceiling to 24 processes', function (?int $amount, int $ceiling, int $owners) {
    $chats = [];
    foreach (array_slice(['Olga', 'Ada', 'Mia'], 0, $owners) as $name) {
        $workspace = workspaceWithAssistant($name, "Of {$name}");
        allow($workspace->owner, 'ai_credits', $amount);
        $chats[] = [conversation($workspace->owner, $workspace), $workspace->owner_id];
    }
    openForCustomers(['ceiling' => $ceiling]);

    $results = $this->race(array_map(fn (int $i): Closure => fn (): array => steps(...$chats[$i % $owners]), range(0, 23)));

    foreach ($results as $result) {
        expect($result)->toBeArray(); // Not the text of an exception, such as a deadlock.
        foreach ($result['highest'] as $owner => $highest) {
            expect($highest)->toBeLessThanOrEqual($owner === 0 ? $ceiling : $amount ?? $ceiling);
        }
    }
    $used = array_sum(array_column($results, 'used'));
    $all = DB::table('ai_customer_usage')->where('owner_id', 0)->sole();
    $theirs = DB::table('ai_customer_usage')->where('owner_id', '!=', 0);
    expect((int) $all->used)->toBe($used)->toBeGreaterThan(min($ceiling, $owners * ($amount ?? $ceiling)) - 10 * $owners)
        ->and((int) $all->held)->toBe(0)->and((int) $theirs->sum('held'))->toBe(0)->and((int) $theirs->sum('used'))->toBe($used)
        ->and((int) DB::table('ai_customer_requests')->where('status', 'settled')->sum('credits'))->toBe($used)
        ->and(DB::table('ai_customer_requests')->count())->toBe(array_sum(array_column($results, 'steps')));
})->with(['one owner' => [1000, 5000, 1], 'three owners under one ceiling' => [null, 1000, 3], 'both limits' => [1000, 2500, 3]]);

it('counts the hold of a killed process once, whoever finds it', function () {
    $acme = workspaceWithAssistant();
    allow($acme->owner, 'ai_credits', 1000);
    $chat = conversation($acme->owner, $acme);
    $this->race([fn (): int => app(CreditLedger::class)->hold($chat, 400)]); // Its process is killed right after.
    $hold = (int) DB::table('ai_customer_requests')->sole()->id;

    $this->travel(14)->minutes();
    expect(fn () => app(CreditLedger::class)->hold($chat, 601))->toThrow(OutOfCredits::class)
        ->and(DB::table('ai_customer_requests')->find($hold)->status)->toBe('held');

    $this->travel(1)->minutes();
    // Half find it too old, and half come back with an answer after all.
    $results = $this->race(array_map(fn (int $i): Closure => $i % 2 === 0
        ? fn () => app(CreditLedger::class)->expire()
        : fn (): bool => app(CreditLedger::class)->settle($hold, 'openrouter', 'some/model', 400_000, 0), range(0, 23)));

    expect(array_filter($results, is_string(...)))->toBe([])->and(count(array_filter($results)))->toBeLessThanOrEqual(1);
    foreach ([$acme->owner_id, 0] as $owner) {
        expect(DB::table('ai_customer_usage')->where('owner_id', $owner)->sole())->used->toEqual(400)->held->toEqual(0);
    }
});

it('makes the first rows of a month again after a deadlock', function () {
    $acme = workspaceWithAssistant();
    allow($acme->owner, 'ai_credits', 1000);
    $chat = conversation($acme->owner, $acme);
    $deadlocks = 0;
    DB::beforeExecuting(function (string $query) use (&$deadlocks): void {
        if (str_starts_with($query, 'insert ignore into `ai_customer_usage`') && $deadlocks++ === 0) {
            throw new PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock');
        }
    });

    app(CreditLedger::class)->hold($chat, 10);

    expect($deadlocks)->toBe(2)->and(DB::table('ai_customer_usage')->pluck('held')->all())->toEqual([10, 10]);
});
