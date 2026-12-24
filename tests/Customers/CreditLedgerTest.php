<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Sunrice\Admin\Settings\SettingsStore;
use Sunrice\AiAssistant\Customers\CreditLedger;
use Sunrice\AiAssistant\Customers\Credits;
use Sunrice\AiAssistant\Customers\CustomerSettings;
use Sunrice\AiAssistant\Customers\OutOfCredits;
use Sunrice\Saas\Facades\Saas;

beforeEach(function () {
    $this->travelTo('2027-01-10 09:00');
    $this->acme = workspaceWithAssistant();
    $this->olga = $this->acme->owner;
    allow($this->olga, 'ai_credits', 100);
    $this->chat = conversation($this->olga, $this->acme);
    $this->ledger = app(CreditLedger::class);
});

/** "used/held" of an owner in a month, 0 for the whole app. */
function account(int $owner, string $month = '2027-01'): string
{
    $row = DB::table('ai_customer_usage')->where('owner_id', $owner)->where('month', $month)->first();

    return $row === null ? '-' : "{$row->used}/{$row->held}";
}

function step(int $id): stdClass
{
    return DB::table('ai_customer_requests')->find($id);
}

/** Settles it with a model of 1 credit for 1,000 tokens in. */
function settle(int $hold, int $credits): bool
{
    return app(CreditLedger::class)->settle($hold, 'openrouter', 'some/model', $credits * 1000, 0);
}

it('holds the most a step can cost, and settles what it did', function () {
    $hold = $this->ledger->hold($this->chat, 30);
    expect(account($this->olga->id))->toBe('0/30')->and(account(0))->toBe('0/30')->and(Saas::for($this->olga)->remaining('ai_credits'))->toBe(70);

    expect($this->ledger->settle($hold, 'openrouter', 'anthropic/claude-haiku-5.5', 2000, 1000, 1))->toBeTrue()
        ->and(account($this->olga->id))->toBe('6/0')->and(account(0))->toBe('6/0')->and(Saas::for($this->olga)->used('ai_credits'))->toBe(6)
        ->and(step($hold))->status->toBe('settled')->owner_id->toBe($this->olga->id)->user_id->toBe($this->olga->id)->workspace_id->toBe($this->acme->id)
        ->conversation_id->toBe($this->chat->id)->month->toBe('2027-01')->model->toBe('anthropic/claude-haiku-5.5')->fallback_index->toBe(1)->tokens_in->toBe(2000)->tokens_out->toBe(1000)->credits->toBe(6)->cost->toBeNull();
});

it('refuses what is more than the owner has or than all have', function (?int $amount, ?int $ceiling, bool $ofTheApp) {
    allow($this->olga, 'ai_credits', $amount);
    openForCustomers(['ceiling' => $ceiling]);
    settle($this->ledger->hold($this->chat, 40), 40);
    $hold = $this->ledger->hold($this->chat, 60); // Exactly all there is.

    expect(fn () => $this->ledger->hold($this->chat, 1))->toThrow(fn (OutOfCredits $e) => expect($e->ofTheApp)->toBe($ofTheApp))
        ->and(account($this->olga->id))->toBe('40/60')->and(account(0))->toBe('40/60')->and(DB::table('ai_customer_requests')->count())->toBe(2);
    settle($hold, 59);
    expect($this->ledger->hold($this->chat, 1))->toBeInt();
})->with(['the owner' => [100, 5000, false], 'the app' => [1000, 100, true], 'the app, with an unlimited owner' => [null, 100, true]]);

it('gives nothing without an amount or a ceiling', function () {
    allow($this->olga, 'ai_credits', 0);
    expect(fn () => $this->ledger->hold($this->chat, 1))->toThrow(OutOfCredits::class);
    allow($this->olga, 'ai_credits', null);
    openForCustomers(['ceiling' => null]);
    expect(fn () => $this->ledger->hold($this->chat, 1))->toThrow(OutOfCredits::class)->and(fn () => $this->ledger->hold($this->chat, 0))->toThrow(InvalidArgumentException::class);
});

it('counts a step that cost more than its hold in full', function () {
    settle($this->ledger->hold($this->chat, 90), 120);

    expect(account($this->olga->id))->toBe('120/0')->and(Saas::for($this->olga)->remaining('ai_credits'))->toBe(0)
        ->and(fn () => $this->ledger->hold($this->chat, 1))->toThrow(OutOfCredits::class);
});

it('settles once', function () {
    $hold = $this->ledger->hold($this->chat, 30);

    expect(settle($hold, 10))->toBeTrue()->and(settle($hold, 10))->toBeFalse()->and(settle(999, 10))->toBeFalse()->and(account($this->olga->id))->toBe('10/0')->and(account(0))->toBe('10/0');
});

it('counts a hold that nobody settled as used after 15 minutes, once', function (Closure $look) {
    $hold = $this->ledger->hold($this->chat, 30);
    $this->travel(14)->minutes();
    $this->ledger->expire();
    expect(account($this->olga->id))->toBe('0/30');

    $this->travel(1)->minutes();
    $look($this);
    $look($this);
    expect(str_starts_with(account($this->olga->id), '30/'))->toBeTrue()->and(step($hold))->status->toBe('expired')->credits->toBe(30)
        ->and(settle($hold, 5))->toBeFalse()->and(str_starts_with(account(0), '30/'))->toBeTrue();
})->with([
    'the next step' => fn ($test) => $test->ledger->hold($test->chat, 1),
    'the daily cleanup' => fn ($test) => $test->artisan('ai-assistant:prune')->assertSuccessful(),
]);

it('settles a step over the end of the month in the month of its hold', function () {
    config(['sunrice-admin.timezone' => 'Asia/Jakarta']);
    $this->travelTo('2027-01-31 16:59'); // 23:59 there.
    $hold = $this->ledger->hold($this->chat, 30);
    $late = $this->ledger->hold($this->chat, 20);
    $this->travel(2)->minutes();
    settle($hold, 12);
    expect(account($this->olga->id))->toBe('12/20')->and(account($this->olga->id, '2027-02'))->toBe('-')->and(step($hold)->month)->toBe('2027-01')
        ->and(Saas::for($this->olga)->used('ai_credits'))->toBe(0);

    $this->travel(20)->minutes();
    $this->ledger->hold($this->chat, 5);
    expect(account($this->olga->id))->toBe('32/0')->and(step($late)->status)->toBe('expired')->and(account($this->olga->id, '2027-02'))->toBe('0/5')->and(account(0, '2027-02'))->toBe('0/5');
});

it('charges who owns the workspace when a step starts', function () {
    settle($this->ledger->hold($this->chat, 30), 30);
    $hold = $this->ledger->hold($this->chat, 30);
    admit($mia = person('Mia'), $this->acme);
    allow($mia, 'workspaces', null);
    allow($mia, 'ai_credits', 50);
    transfer($this->acme, $mia);
    settle($hold, 20);
    settle($this->ledger->hold($this->chat, 50), 7);

    expect(account($this->olga->id))->toBe('50/0')->and(account($mia->id))->toBe('7/0')->and(account(0))->toBe('57/0');
});

it('counts a smaller amount or limit at once', function () {
    settle($this->ledger->hold($this->chat, 50), 50);
    allow($this->olga, 'ai_credits', 50);
    expect(fn () => $this->ledger->hold($this->chat, 1))->toThrow(OutOfCredits::class);
    allow($this->olga, 'ai_credits', 100);
    // Saved by another process, while this one remembers the settings.
    app(CustomerSettings::class);
    DB::table('sunrice_settings')->where('key', 'ai-customers')->update(['values' => json_encode(['enabled' => true, 'tier' => 'paid', 'ceiling' => 50, 'keepDays' => 90])]);
    cache()->forget(SettingsStore::CACHE_KEY);
    expect(fn () => $this->ledger->hold($this->chat, 1))->toThrow(OutOfCredits::class);
});

it('weighs tokens by model, and knows a cost only with a price', function () {
    config(['ai-assistant.customers.weights' => ['a/*' => ['in' => 2, 'out' => 10], '*' => ['in' => 1, 'out' => 4], 'a/big-*' => ['in' => 5, 'out' => 20]],
        'ai-assistant.customers.prices' => ['a/*' => ['in' => 1.5, 'out' => 6]]]);

    expect(Credits::of('b/x', 1000, 1000))->toBe(5)->and(Credits::of('a/x', 1000, 1000))->toBe(12)->and(Credits::of('a/big-1', 1000, 1000))->toBe(25)
        ->and(Credits::of('b/x', 1, 0))->toBe(1)->and(Credits::of('b/x', 0, 0))->toBe(0)->and(Credits::of('b/x', 1001, 0))->toBe(2)
        ->and(Credits::cost('a/x', 2_000_000, 500_000))->toBe(6.0)->and(Credits::cost('b/x', 5, 5))->toBeNull();
    config(['ai-assistant.customers.weights' => []]);
    expect(Credits::of('b/x', 1000, 1000))->toBe(5);
});
