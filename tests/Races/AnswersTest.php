<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\TextResponse;
use Sunrice\AiAssistant\Customers\Chat\CustomerAgent;
use Sunrice\AiAssistant\Customers\Conversation;
use Sunrice\AiAssistant\Customers\WorkspaceSwitch;
use Workbench\App\Customers\Tools\Careless;

/* Whole answers at the same time, over the route. The provider is made up. */
beforeEach(function () {
    // The cache is shared by the processes, as in an app with more than one.
    Schema::hasTable('cache') || (require __DIR__.'/../../vendor/orchestra/testbench-core/laravel/migrations/0001_01_01_000001_testbench_create_cache_table.php')->up();
    config(['cache.default' => 'database', 'cache.stores.database.connection' => null, 'ai-assistant.customers.per_minute' => 100,
        'ai-assistant.customers.at_once_per_person' => 20, 'ai-assistant.customers.at_once_per_owner' => 20]);
    Careless::$does = null;
    $this->a = workspaceWithAssistant();
    allow($this->a->owner, 'ai_credits', 1000);
    $this->actingAs($this->a->owner, 'account');
});

/** Sends a message; counts itself as done, for those that wait: 'answered', or why it wasn't. */
function sendOne(Conversation $chat): string
{
    $response = test()->postJson("/app/assistant/chats/{$chat->id}/messages", ['message' => 'Hello?', 'companies' => ['OpenRouter', 'Anthropic', 'OpenAI']]);
    $why = $response->getStatusCode() === 200 ? (preg_match('/"data-stopped".*?"why":"(\w+)"/', $response->streamedContent(), $found) ? $found[1] : 'answered') : (string) $response->json('why', $response->getContent());
    DB::table('cache')->insert(['key' => 'done:'.uniqid('', true), 'value' => $why, 'expiration' => PHP_INT_MAX]);

    return $why;
}

/** An answer that takes until so many others were refused. */
function answersOnceRefused(int $others): void
{
    CustomerAgent::fake(function () use ($others): TextResponse {
        for ($i = 0; $i < 600 && DB::table('cache')->where('key', 'like', 'done:%')->count() < $others; $i++) {
            usleep(50_000);
        }

        return new TextResponse('Yes.', new TextUsage(4000, 0), new Meta('ai-assistant-0', 'anthropic/claude-haiku-5.5'));
    });
}

it('gives one answer at a time in a chat', function () {
    $chat = conversation($this->a->owner, $this->a);
    answersOnceRefused(11);

    $results = $this->race(array_fill(0, 12, fn (): string => sendOne($chat)));

    expect(array_count_values($results))->toEqual(['answered' => 1, 'busy' => 11])->and(DB::table('ai_customer_requests')->count())->toBe(1);
});

it('gives no more answers at once than there are places', function () {
    config(['ai-assistant.customers.at_once' => 3]);
    $runs = [];
    for ($i = 0; $i < 12; $i++) { // Each of another owner, so that only the places of the app count.
        $workspace = workspaceWithAssistant("Owner {$i}", "Workspace {$i}");
        allow($workspace->owner, 'ai_credits', 1000);
        $chat = conversation($workspace->owner, $workspace);
        $runs[] = fn (): string => $this->actingAs($workspace->owner, 'account') ? sendOne($chat) : '';
    }
    answersOnceRefused(9);

    $results = $this->race($runs);

    expect(array_count_values($results))->toEqual(['answered' => 3, 'busy' => 9])->and(DB::table('ai_customer_requests')->count())->toBe(3);
});

it('has an answer for the next owner, however many one person asks for', function () {
    config(['ai-assistant.customers.at_once' => 3, 'ai-assistant.customers.at_once_per_person' => 2]);
    $b = workspaceWithAssistant('Bob', 'Bakery');
    allow($b->owner, 'ai_credits', 1000);
    $chats = array_map(fn (): Conversation => conversation($this->a->owner, $this->a), range(1, 12));
    $theirs = conversation($b->owner, $b);
    answersOnceRefused(10);
    $runs = array_map(fn (Conversation $chat): Closure => fn (): string => sendOne($chat), $chats);
    $runs[] = function () use ($b, $theirs): string {
        for ($i = 0; $i < 600 && DB::table('cache')->where('key', 'like', 'done:%')->count() < 10; $i++) { // Once the first two are at work.
            usleep(20_000);
        }

        return $this->actingAs($b->owner, 'account') ? sendOne($theirs) : '';
    };

    $results = $this->race($runs);

    expect(array_pop($results))->toBe('answered')->and(array_count_values($results))->toEqual(['answered' => 2, 'busy' => 10]);
});

it('has a place left when all members of one owner ask', function () {
    config(['ai-assistant.customers.at_once' => 4, 'ai-assistant.customers.at_once_per_person' => 1, 'ai-assistant.customers.at_once_per_owner' => 3]);
    WorkspaceSwitch::set($this->a->owner, $this->a->id, true, true);
    $runs = [];
    for ($i = 0; $i < 8; $i++) {
        admit($member = person("Member {$i}"), $this->a);
        $chat = conversation($member, $this->a);
        $runs[] = fn (): string => $this->actingAs($member, 'account') ? sendOne($chat) : '';
    }
    answersOnceRefused(5);

    expect(array_count_values($this->race($runs)))->toEqual(['answered' => 3, 'busy' => 5]);
    $places = DB::table('cache_locks')->where('key', 'like', '%ai-customers:p%')->orWhere('key', 'like', '%ai-customers:owner%')->count();
    expect($places)->toBe(0); // All of them given back.
});

it('counts the messages of a minute that come together', function () {
    config(['ai-assistant.customers.at_once' => 20, 'ai-assistant.customers.per_minute' => 4]);
    $chats = array_map(fn (): Conversation => conversation($this->a->owner, $this->a), range(1, 12));
    answersOnceRefused(8);

    $results = $this->race(array_map(fn (Conversation $chat): Closure => fn (): string => sendOne($chat), $chats));

    expect(array_count_values($results))->toEqual(['answered' => 4, 'slow' => 8]);
});

it('never answers for more than the amount', function () {
    config(['ai-assistant.customers.at_once' => 20]);
    allow($this->a->owner, 'ai_credits', 30); // Each holds about 10 and uses 5.
    $chats = array_map(fn (): Conversation => conversation($this->a->owner, $this->a), range(1, 12));
    answersOnceRefused(0);

    $results = $this->race(array_map(fn (Conversation $chat): Closure => fn (): string => sendOne($chat), $chats));

    $answered = array_count_values($results)['answered'];
    expect($answered)->toBeGreaterThan(1)->and(array_diff($results, ['answered', 'credits']))->toBe([])
        ->and(DB::table('ai_customer_usage')->where('owner_id', $this->a->owner_id)->sole())->used->toEqual($answered * 5)->used->toBeLessThanOrEqual(30)->held->toEqual(0);
});

it('gives the places of a killed process back after the time of one step', function () {
    config(['ai-assistant.timeout' => -54]); // So a place lasts for 6 seconds.
    $chat = conversation($this->a->owner, $this->a);
    CustomerAgent::fake(fn () => posix_kill(posix_getpid(), SIGKILL));
    expect($this->race([fn (): string => sendOne($chat)]))->toBe([null]);

    CustomerAgent::fake(['Yes.']);
    expect(sendOne($chat))->toBe('busy');
    sleep(7);
    expect(sendOne($chat))->toBe('answered');
});

it('keeps the places of a long answer from others, step after step', function () {
    config(['ai-assistant.timeout' => -54, 'ai-assistant.customers.at_once' => 1]);
    $b = workspaceWithAssistant('Bob', 'Bakery');
    allow($b->owner, 'ai_credits', 1000);
    [$chat, $theirs] = [conversation($this->a->owner, $this->a), conversation($b->owner, $b)];
    CustomerAgent::fake([...array_map(fn (int $i): ToolCall => new ToolCall((string) $i, 'careless', []), range(1, 5)), 'Done.']);
    Careless::$does = fn () => usleep(2_000_000);

    $start = microtime(true);
    [[$long, $end], $others] = $this->race([
        fn (): array => [sendOne($chat), microtime(true) - $start],
        function () use ($b, $theirs, $start): array {
            $this->actingAs($b->owner, 'account');
            CustomerAgent::fake(['Yes.']);
            $heard = [];
            while (($at = microtime(true) - $start) < 9) {
                $at > 1 && $heard[] = [sendOne($theirs), $at];
                usleep(500_000);
            }

            return $heard;
        },
    ]);
    $meanwhile = array_filter($others, fn (array $try): bool => $try[1] < $end - 1); // It works for 10 seconds or more.

    expect($long)->toBe('answered')->and(max(array_column($meanwhile, 1)))->toBeGreaterThan(7) // Longer than a place lasts.
        ->and(array_unique(array_column($meanwhile, 0)))->toBe(['busy']);
});

afterEach(fn () => array_map(fn (string $table) => DB::table($table)->delete(), ['cache', 'cache_locks']));
