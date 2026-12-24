<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Sunrice\AiAssistant\Models\AssistantChange;
use Sunrice\AiAssistant\Tools\BridgeResult;
use Sunrice\AiAssistant\Tools\ConfirmationGate;
use Sunrice\AiAssistant\Tools\McpBridge;
use Sunrice\Commerce\Features\Features;
use Sunrice\Commerce\Settings\StoreSettings;

/** Confirms $cards calls, then lets two processes run each of them at the same moment. Returns how often each call ran. */
function runInTwoProcesses(int $cards): array
{
    $gate = app(ConfirmationGate::class);
    $user = auth()->user();
    foreach (range(1, $cards) as $n) {
        $gate->answer($user, $gate->request($user, 'commerce_refund_order', ['id' => $n], "Refund order {$n}")['id'], true);
    }

    // No connection is shared with the children: each opens its own.
    DB::purge('claims');
    $log = tempnam(sys_get_temp_dir(), 'aia');
    $start = microtime(true) + 0.3;
    $children = [];
    foreach ([1, 2] as $child) {
        $pid = pcntl_fork();
        if ($pid === 0) {
            try {
                foreach (range(1, $cards) as $n) {
                    // Both reach the same card together.
                    while (microtime(true) < $start + $n * 0.02) {
                    }
                    try {
                        $ran = app(ConfirmationGate::class)->consume($user, 'commerce_refund_order', ['id' => $n]) !== null;
                    } catch (Throwable) {
                        $ran = false;
                    }
                    if ($ran) {
                        file_put_contents($log, "{$n}\n", FILE_APPEND | LOCK_EX);
                    }
                }
            } finally {
                // Nothing of the test runner may run twice.
                posix_kill(getmypid(), SIGKILL);
            }
        }
        $children[] = $pid;
    }
    array_map(fn (int $pid) => pcntl_waitpid($pid, $status), $children);
    $ran = array_count_values(file($log, FILE_IGNORE_NEW_LINES));
    unlink($log);

    return array_map(fn (int $n): int => $ran[$n] ?? 0, range(1, $cards));
}

it('runs a confirmed call once, also when two processes get to it together', function () {
    $folder = sys_get_temp_dir().'/aia-'.bin2hex(random_bytes(6));
    File::makeDirectory($folder);
    touch("{$folder}/claims.sqlite");
    superAdmin();
    $connection = config('database.default');
    config([
        'cache.stores.aia' => ['driver' => 'file', 'path' => "{$folder}/cache"],
        'cache.default' => 'aia',
        'database.connections.claims' => ['driver' => 'sqlite', 'database' => "{$folder}/claims.sqlite", 'prefix' => '', 'busy_timeout' => 5000],
        'database.default' => 'claims',
    ]);
    try {
        foreach (glob(dirname(__DIR__, 2).'/database/migrations/*_create_ai_assistant_confirmations_table.php') as $migration) {
            (require $migration)->up();
        }

        expect(array_filter(runInTwoProcesses(50), fn (int $times): bool => $times !== 1))->toBe([]);
    } finally {
        DB::purge('claims');
        config(['database.default' => $connection]);
        File::deleteDirectory($folder);
    }
})->skip(! function_exists('pcntl_fork'), 'Needs the pcntl extension.');

it('claims the call before it runs, and refuses a request that comes second', function () {
    superAdmin();
    $before = storeFeature('wishlist');
    $call = ['feature' => 'wishlist', 'on' => ! $before, 'confirm' => true];
    $card = useTool('commerce_set_store_feature', $call)['confirmation'];
    $this->postJson("/admin/ai-assistant/confirmations/{$card['id']}/approve")->assertOk();
    // Another request reads the card as confirmed too, and takes its run just before this one.
    $claims = [];
    DB::listen(function ($query) use (&$claims, $card): void {
        if ($claims === [] && str_starts_with($query->sql, 'select exists') && in_array($card['id'], $query->bindings, true)) {
            $claims[] = DB::table(ConfirmationGate::TABLE)->insert(['id' => $card['id'], 'created_at' => now()]);
        }
    });

    $result = useTool('commerce_set_store_feature', $call);

    expect($claims)->toBe([true])
        ->and($result['error'])->toContain('Not run again')
        ->and(storeFeature('wishlist'))->toBe($before)
        ->and(AssistantChange::query()->count())->toBe(0);
    // Asked again: a new card, which waits for its own Confirm.
    $again = useTool('commerce_set_store_feature', $call)['confirmation'];
    expect($again['status'])->toBe('pending')->and($again['id'])->not->toBe($card['id']);
});

it('says that a confirmed call failed, and runs it again only after a new Confirm', function (Closure $failure, string $says) {
    superAdmin();
    $on = ! storeFeature('wishlist');
    $call = ['feature' => 'wishlist', 'on' => $on, 'confirm' => true];
    $card = useTool('commerce_set_store_feature', $call)['confirmation'];
    $this->postJson("/admin/ai-assistant/confirmations/{$card['id']}/approve")->assertOk();
    $runs = 0;
    // Only the confirmed call fails; the same call without a Confirm asks, as ever.
    app()->instance(McpBridge::class, new class(app(McpBridge::class), function () use (&$runs, $failure) {
        $runs++;
        // Claimed already while it runs.
        expect(DB::table(ConfirmationGate::TABLE)->count())->toBe(1);

        return $failure();
    })
    {
        public function __construct(private McpBridge $bridge, private Closure $run) {}

        public function call(string $tool, array $arguments): BridgeResult
        {
            return ($arguments['confirm'] ?? false) === true ? ($this->run)() : $this->bridge->call($tool, $arguments);
        }
    });

    $result = useTool('commerce_set_store_feature', $call);
    expect($result['error'])->toContain('The confirmed call failed')->toContain($says)->toContain('nothing runs again by itself')->not->toContain('secret detail')
        ->and(app(ConfirmationGate::class)->find(auth()->user(), $card['id'])['status'])->toBe('failed');

    // The model tries again at once: a new card, and nothing ran.
    $again = useTool('commerce_set_store_feature', $call);
    expect($again['needs_confirmation'])->toBeTrue()->and($again['confirmation']['status'])->toBe('pending')
        ->and($again['confirmation']['id'])->not->toBe($card['id'])->and($runs)->toBe(1);

    // The old card can't be confirmed again; the new one can.
    app()->forgetInstance(McpBridge::class);
    $this->postJson("/admin/ai-assistant/confirmations/{$card['id']}/approve")->assertJsonPath('confirmation.status', 'failed');
    expect(useTool('commerce_set_store_feature', $call))->toHaveKey('needs_confirmation');
    $this->postJson("/admin/ai-assistant/confirmations/{$again['confirmation']['id']}/approve")->assertJsonPath('confirmation.status', 'approved');
    expect(useTool('commerce_set_store_feature', $call)['changed'])->toBeTrue()->and(storeFeature('wishlist'))->toBe($on);
})->with([
    'an error' => [fn () => BridgeResult::failed('The payment service said no.'), 'The payment service said no.'],
    'an exception' => [fn () => throw new RuntimeException('secret detail'), 'don\'t guess'],
]);

it('forgets old claims, not those of cards that may still be open', function () {
    foreach (['old' => now()->subDays(3), 'new' => now()->subMinutes(5)] as $id => $at) {
        DB::table(ConfirmationGate::TABLE)->insert(['id' => $id, 'created_at' => $at]);
    }

    $this->artisan('ai-assistant:prune')->assertSuccessful();

    expect(DB::table(ConfirmationGate::TABLE)->pluck('id')->all())->toBe(['new']);
});

function storeFeature(string $feature): bool
{
    app()->forgetInstance(StoreSettings::class);
    app()->forgetInstance(Features::class);

    return app(Features::class)->switchedOn($feature);
}
