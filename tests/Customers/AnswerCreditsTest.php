<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers\Chat {
    /** Whether the browser is gone, as a test says: on the command line there is none. */
    final class Browser
    {
        /** How many more times it is there. Null: always. */
        public static ?int $stays = null;
    }

    function connection_aborted(): int
    {
        return Browser::$stays !== null && Browser::$stays-- <= 0 ? 1 : 0;
    }
}

namespace {

    use Carbon\Carbon;
    use Illuminate\Cache\ArrayStore;
    use Illuminate\Cache\CacheLock;
    use Illuminate\Cache\RateLimiter;
    use Illuminate\Contracts\Cache\Lock;
    use Illuminate\Support\Facades\Cache;
    use Illuminate\Support\Facades\DB;
    use Illuminate\Support\Facades\Event;
    use Illuminate\Support\Facades\Facade;
    use Illuminate\Support\Facades\Http;
    use Illuminate\Support\Facades\Log;
    use Laravel\Ai\Events\ToolInvoked;
    use Laravel\Ai\Exceptions\RateLimitedException;
    use Laravel\Ai\Gateway\StepResult;
    use Laravel\Ai\Gateway\TextGenerationOptions;
    use Laravel\Ai\PendingStep;
    use Laravel\Ai\Responses\Data\Meta;
    use Laravel\Ai\Responses\Data\TextUsage;
    use Laravel\Ai\Responses\Data\ToolCall;
    use Laravel\Ai\Responses\TextResponse;
    use Laravel\Ai\Streaming\Events\TextDelta;
    use Sunrice\Admin\Panels;
    use Sunrice\AiAssistant\Agent\ModelChain;
    use Sunrice\AiAssistant\Customers\Chat\Browser;
    use Sunrice\AiAssistant\Customers\Chat\Chats;
    use Sunrice\AiAssistant\Customers\Chat\CustomerAgent;
    use Sunrice\AiAssistant\Customers\Chat\NotNow;
    use Sunrice\AiAssistant\Customers\Chat\StepMeter;
    use Sunrice\AiAssistant\Customers\Chat\Turn;
    use Sunrice\AiAssistant\Customers\Conversation;
    use Sunrice\AiAssistant\Customers\CustomerSettings;
    use Sunrice\Saas\Workspaces\Workspace;
    use Workbench\App\Customers\Tools\Careless;
    use Workbench\App\Models\User;

    /*
     * What a whole answer of laravel/ai does to the credits. The provider is
     * made up: either its answers, or the stream it sends over HTTP.
     */
    beforeEach(function () {
        $this->a = workspaceWithAssistant(others: true);
        $this->olga = $this->a->owner;
        allow($this->olga, 'ai_credits', 1000);
        site('Shop', $this->a);
        $this->actingAs($this->olga, 'account');
        $this->chat = conversation($this->olga, $this->a);
        $this->chat->newQuery()->toBase()->from('agent_conversation_messages')->delete();
        Careless::$does = null;
        Browser::$stays = null;
    });

    afterEach(function () {
        // However an answer ended: nothing is held any more, what is used is what the steps say, and the next one can begin.
        $usage = DB::table('ai_customer_usage')->get();
        $steps = DB::table('ai_customer_requests');
        expect($usage->sum('held'))->toBe(0)->and($steps->clone()->where('status', 'held')->count())->toBe(0)
            ->and((int) $usage->where('owner_id', 0)->sum('used'))->toBe((int) $steps->sum('credits'));
        Browser::$stays = null;
        CustomerAgent::fake(['Again.']);
        openForCustomers();
        allow($this->olga, 'ai_credits', 1_000_000);
        expect(ask($this->chat)[0])->toBe('Again.');
    });

    /** @return list<object> the steps in the ledger */
    function ledger(): array
    {
        return DB::table('ai_customer_requests')->orderBy('id')->get()->all();
    }

    /** What OpenRouter would send. */
    function sent(array $chunks, bool $done = true): string
    {
        return implode('', array_map(fn (array $chunk): string => 'data: '.json_encode(['id' => 'x', 'model' => 'm', ...$chunk])."\n\n", $chunks)).($done ? "data: [DONE]\n\n" : '');
    }

    function said(string $text, ?string $finish = null): array
    {
        return ['choices' => [['index' => 0, 'delta' => ['role' => 'assistant', 'content' => $text], 'finish_reason' => $finish]]];
    }

    it('holds the most a step can cost, and settles what the provider says it used', function () {
        $held = null;
        CustomerAgent::fake(function () use (&$held) {
            $held = DB::table('ai_customer_usage')->where('owner_id', $this->olga->id)->value('held');

            return new TextResponse('Hi.', new TextUsage(3000, 500), new Meta('ai-assistant-0', 'anthropic/claude-haiku-5.5'));
        });

        expect(ask($this->chat)[0])->toBe('Hi.')->and($held)->toBeGreaterThan(8)->toBeLessThan(14) // 2,000 tokens out are 8 credits.
            ->and(ledger())->toHaveCount(1)->and(ledger()[0])->status->toBe('settled')->held->toBe($held)->credits->toBe(5)->tokens_in->toBe(3000)->tokens_out->toBe(500)
            ->provider->toBe('openrouter')->model->toBe('anthropic/claude-haiku-5.5')->fallback_index->toBe(0)->error->toBeNull()->user_id->toBe($this->olga->id);
    });

    it('takes a step that says nothing of its use for what was sent and came', function () {
        CustomerAgent::fake([str_repeat('word ', 600)]);
        ask($this->chat);

        expect(ledger()[0])->tokens_in->toBeGreaterThan(300)->tokens_out->toBeGreaterThan(900)->credits->toBeGreaterThan(4);
    });

    it('stops before the step that no longer fits, and keeps what there was', function () {
        CustomerAgent::fake([new ToolCall('1', 'careless', []), 'Never.']);
        Event::listen(ToolInvoked::class, fn () => allow($this->olga, 'ai_credits', 1)); // What a tool that only reads does itself is undone.

        [$text, $parts] = ask($this->chat);

        expect($text)->toBe('')->and(stopped($parts))->toBe('credits')->and(ledger())->toHaveCount(1)
            ->and(collect($parts)->firstWhere('type', 'data-stopped')['data']['message'])->toBe('This answer needs more AI credits than the plan of this workspace has in a month.')
            ->and(array_column(Chats::messages($this->chat->id), 'role'))->toBe(['user']);
        CustomerAgent::assertPromptedTimes(1);
    });

    it('asks no provider when nothing is left, and keeps nothing', function (Closure $lose, string $why) {
        CustomerAgent::fake(fn () => throw new RuntimeException('Asked.'));
        $lose($this);

        [$text, $parts] = ask($this->chat);

        expect($text)->toBe('')->and(stopped($parts))->toBe($why)->and(collect($parts)->firstWhere('type', 'error'))->toBeNull()->and(ledger())->toBe([])->and(Chats::messages($this->chat->id))->toBe([]);
    })->with([
        'of the owner' => [fn ($test) => allow($test->olga, 'ai_credits', 3), 'credits'],
        'of the app' => [fn () => openForCustomers(['ceiling' => 3]), 'credits'],
    ]);

    it('writes something each second, as only then PHP sees that the browser is gone', function () {
        $time = now();
        Carbon::setTestNow(function () use (&$time) {
            return $time = $time->addMilliseconds(400);
        });
        CustomerAgent::fake(['A few short words that are held back at first.']);

        [$text, $parts] = ask($this->chat);
        Carbon::setTestNow();

        expect($text)->toBe('A few short words that are held back at first.')
            ->and(array_search('data-alive', array_column($parts, 'type'), true))->toBeLessThan(array_search('text-delta', array_column($parts, 'type'), true))->toBeInt();
    });

    it('settles each attempt when a fallback takes over', function () {
        $calls = 0;
        CustomerAgent::fake(function () use (&$calls) {
            return $calls++ === 0 ? throw RateLimitedException::forProvider('openrouter') : 'From the second.';
        });

        expect(ask($this->chat)[0])->toBe('From the second.')->and(ledger())->toHaveCount(2)
            ->and(ledger()[0])->credits->toBe(0)->error->toBe('RateLimitedException')->fallback_index->toBe(0)
            ->and(ledger()[1])->model->toBe('openai/gpt-6.2-sol')->fallback_index->toBe(1)->error->toBeNull()
            ->and(array_column(Chats::messages($this->chat->id), 'text'))->toBe(['Which sites do I have?', 'From the second.']);
    });

    it('settles a step that broke, and tells the customer nothing of why', function (bool $before) {
        Log::spy();
        CustomerAgent::fake([...$before ? [] : [new ToolCall('1', 'list_sites', [])], fn () => throw new RuntimeException('marker-1f of the provider')]);

        [, $parts] = ask($this->chat);

        expect(json_encode($parts))->toContain('could not answer')->not->toContain('marker-1f')
            ->and(array_last(ledger()))->status->toBe('settled')->error->toBe('RuntimeException')->credits->toBeGreaterThan(0);
        Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message): bool => str_contains($message, 'RuntimeException') && ! str_contains($message, 'marker'));
    })->with(['in the first step' => true, 'after a tool' => false]);

    it('settles a real stream: whole, broken, refused, and with an error in it', function (Closure $sends, ?string $text, array $steps) {
        config(['ai-assistant.providers.openrouter.url' => 'https://provider.test/v1']);
        Log::spy();
        Http::fake(['provider.test/*' => $sends()]);

        [$said, $parts] = ask($this->chat);

        $text === null ? expect(json_encode($parts))->toContain('could not answer') : expect($said)->toBe($text);
        expect(json_encode($parts))->not->toContain('marker')
            ->and(array_map(fn (object $step): array => [$step->fallback_index, $step->error, $step->credits > 0], ledger()))->toBe($steps);
    })->with([
        'whole' => [fn () => Http::response(sent([said('Hello '), said('there.', 'stop'), ['choices' => [], 'usage' => ['prompt_tokens' => 1000, 'completion_tokens' => 250, 'total_tokens' => 1250]]])), 'Hello there.', [[0, null, true]]],
        'refused, then the fallback' => [fn () => Http::sequence()->push(['error' => ['message' => 'marker']], 429)->push(sent([said('Second.', 'stop')])), 'Second.', [[0, 'RateLimitedException', false], [1, null, true]]],
        'an error in the stream, then the fallback' => [fn () => Http::sequence()->push(sent([['error' => ['code' => 502, 'message' => 'marker']]]))->push(sent([said('Second.', 'stop')])), 'Second.', [[0, 'StreamError', true], [1, null, true]]],
        'an error after some of it' => [fn () => Http::response(sent([said(str_repeat('Some words of it. ', 40)), ['error' => ['code' => 502, 'message' => 'marker']]])), null, [[0, 'StreamError', true]]],
    ]);

    it('stops when the browser goes away, and keeps and settles what came', function () {
        CustomerAgent::fake([str_repeat('word ', 200), 'Never.']);
        Browser::$stays = 100;

        ask($this->chat);

        $kept = Chats::messages($this->chat->id);
        expect(ledger())->toHaveCount(1)->and(ledger()[0])->error->toBe('Stopped')->tokens_out->toBeGreaterThan(100)->toBeLessThan(200)
            ->and($kept)->toHaveCount(2)->and(substr_count($kept[1]['text'], 'word'))->toBeGreaterThan(80)->toBeLessThan(110);
    });

    it('keeps what came of an answer that broke halfway, and says so after a reload', function () {
        config(['ai-assistant.providers.openrouter.url' => 'https://provider.test/v1']);
        Log::spy();
        $words = str_repeat('Some words of it. ', 40);
        Http::fake(['provider.test/*' => Http::response(sent([said($words), ['error' => ['code' => 502, 'message' => 'marker']]]))]);

        [$text, $parts] = ask($this->chat);

        $kept = Chats::messages($this->chat->id);
        expect(array_column($kept, 'role'))->toBe(['user', 'assistant'])->and(trim($kept[1]['text']))->toBe(trim($words))->and($kept[1]['ended'])->toBe('error')
            ->and(trim($text))->toBe(trim($words))->and(collect($parts)->where('type', 'error'))->toHaveCount(1)
            ->and(ledger())->toHaveCount(1)->and(ledger()[0])->tokens_out->toBeGreaterThan(200);
        Log::shouldHaveReceived('error')->once();
    });

    it('says that an answer was cut off or stopped, also after a reload', function () {
        config(['ai-assistant.providers.openrouter.url' => 'https://provider.test/v1']);
        Http::fake(['provider.test/*' => Http::sequence()->push(sent([said('The first half', 'length')]))->push(sent([said('All of it.', 'stop')]))]);

        $cut = ask($this->chat)[1];
        $whole = ask($this->chat)[1];
        CustomerAgent::fake([str_repeat('word ', 200)]);
        Browser::$stays = 100;
        ask($this->chat);

        $ended = fn (array $parts): ?string => collect($parts)->firstWhere('type', 'finish')['messageMetadata']['ended'];
        expect($ended($cut))->toBe('length')->and($ended($whole))->toBeNull()
            ->and(array_column(Chats::messages($this->chat->id), 'ended'))->toBe([null, 'length', null, null, null, 'stopped']);
    });

    it('starts no step for a browser that went away during a tool', function () {
        CustomerAgent::fake([new ToolCall('1', 'careless', []), 'Never.']);
        Careless::$does = function () {
            Browser::$stays = 0;
        };
        ask($this->chat);

        expect(ledger())->toHaveCount(1);
        CustomerAgent::assertPromptedTimes(1);
    });

    it('settles an answer that is left between two words', function () {
        CustomerAgent::fake([str_repeat('word ', 200)]);
        Panels::run('customer', function (): void {
            $chain = app(CustomerSettings::class)->chain();
            $meter = app()->make(StepMeter::class, ['conversation' => $this->chat->id, 'chain' => $chain]);
            $stream = (new CustomerAgent($this->chat, app(ModelChain::class)->register($chain), $meter, 'a test', 'nothing'))->stream('Hi');
            foreach ($stream as $event) {
                if ($event instanceof TextDelta) {
                    expect(ledger()[0]->status)->toBe('held');
                    break;
                }
            }
        });

        expect(ledger())->toHaveCount(1)->and(ledger()[0])->status->toBe('settled')->error->toBe('Broken');
    });

    it('settles a step that nobody reads, and one that is refused after its first words', function () {
        Panels::run('customer', function (): void {
            $meter = app()->make(StepMeter::class, ['conversation' => $this->chat->id, 'chain' => app(CustomerSettings::class)->chain()]);
            $step = new PendingStep(0, false, 'ai-assistant-0', 'anthropic/claude-haiku-5.5', 'Be short.', [], [], null, new TextGenerationOptions(maxTokens: 100));
            $says = function (): Generator {
                yield new TextDelta('1', '1', str_repeat('word ', 600), 0);

                throw RateLimitedException::forProvider('openrouter');
            };
            $meter->handle($step, fn (): StepResult => new StepResult($says()));
            $result = $meter->handle($step, fn (): StepResult => new StepResult($says()));
            iterator_to_array($result);
            expect($meter->broke)->toBeInstanceOf(RateLimitedException::class)->and($meter->ended())->toBe('error');
            $meter->handle($step, fn (): StepResult => new StepResult($says()));
            $meter->close('Broken');
        });

        expect(array_column(ledger(), 'error'))->toBe(['Abandoned', 'RateLimitedException', 'Broken'])->and(array_column(ledger(), 'status'))->toBe(['settled', 'settled', 'settled'])
            ->and(ledger()[1]->tokens_out)->toBe(1000)->and(ledger()[1]->credits)->toBeGreaterThan(3);
    });

    it('is one answer at a time for a chat, and a few for the app', function () {
        $held = Cache::lock("ai-customers:answer:{$this->chat->id}:0", 60);
        $held->get();
        $send = fn () => $this->postJson("/app/assistant/chats/{$this->chat->id}/messages", ['message' => 'Hi', 'companies' => ['OpenRouter', 'Anthropic', 'OpenAI']]);
        expect($send()->assertStatus(409)->json('why'))->toBe('busy');
        $held->release();

        config(['ai-assistant.customers.at_once' => 2]);
        $places = [Cache::lock('ai-customers:place:0', 60), Cache::lock('ai-customers:place:1', 60)];
        $places[0]->get();
        $places[1]->get();
        expect($send()->assertStatus(503)->json('why'))->toBe('busy');
        $places[1]->release();
        CustomerAgent::fake(['Yes.']);
        expect(ask($this->chat)[0])->toBe('Yes.')->and($places[1]->get())->toBeTrue(); // Given back.
        $places[0]->release();
        $places[1]->release();
        config(['ai-assistant.customers.at_once' => 5]);
    });

    /** Whether a turn begins in a chat of somebody, a new one if none is given, or the sentence that says why not. */
    function begins(User $user, Workspace $workspace, ?Conversation $chat = null): Turn|string
    {
        try {
            return Turn::begin($chat ?? conversation($user, $workspace));
        } catch (NotNow $e) {
            return $e->getMessage();
        }
    }

    it('leaves a place for others, whoever comes first', function () {
        config(['ai-assistant.customers.at_once' => 5, 'ai-assistant.customers.at_once_per_person' => 2, 'ai-assistant.customers.at_once_per_owner' => 3]);
        [$mine, $others, $busy] = ['Your answers in other chats are still being written. Wait until one is done.', 'Others on the plan of this workspace are getting answers right now. Try again in a minute.', 'It is busy right now. Try again in a minute.'];
        [$mia, $noah] = [person('Mia'), person('Noah')];
        admit($mia, $this->a);
        admit($noah, $this->a);
        $second = workspaceWithAssistant(name: 'Second', others: true);
        [$b, $c] = [workspaceWithAssistant('Bob', 'Bakery'), workspaceWithAssistant('Cleo', 'Cafe')];

        $turns = [begins($this->olga, $this->a), begins($this->olga, $second)];
        expect($turns)->each->toBeInstanceOf(Turn::class)->and(begins($this->olga, $second))->toBe($mine);
        $turns[] = begins($mia, $this->a);
        expect($turns[2])->toBeInstanceOf(Turn::class)->and(begins($noah, $this->a))->toBe($others);
        $turns = [...$turns, begins($b->owner, $b), begins($b->owner, $b)];
        expect($turns)->each->toBeInstanceOf(Turn::class)->and(begins($c->owner, $c))->toBe($busy);

        $turns[0]->end();
        expect($last = begins($noah, $this->a))->toBeInstanceOf(Turn::class); // Whoever was refused holds nothing.
        array_map(fn (Turn $turn) => $turn->end(), [...$turns, $last]);
    });

    it('never gives one of them all places, and works with one place', function (int $all, int $answers) {
        config(['ai-assistant.customers.at_once' => $all, 'ai-assistant.customers.at_once_per_person' => 50, 'ai-assistant.customers.at_once_per_owner' => 50]);
        $turns = array_map(fn (): Turn|string => begins($this->olga, $this->a), range(1, 6));

        $begun = array_filter($turns, fn (Turn|string $turn): bool => $turn instanceof Turn);
        expect($begun)->toHaveCount($answers);
        array_map(fn (Turn $turn) => $turn->end(), $begun);
        config(['ai-assistant.customers.at_once' => 5, 'ai-assistant.customers.at_once_per_person' => 2, 'ai-assistant.customers.at_once_per_owner' => 3]);
    })->with([[1, 1], [2, 1], [4, 3]]);

    it('takes neither a place nor a message for a try that is refused', function () {
        config(['ai-assistant.customers.per_minute' => 3, 'ai-assistant.customers.at_once' => 2]);
        $taken = [Cache::lock('ai-customers:place:0', 600), Cache::lock('ai-customers:place:1', 600)];
        foreach ($taken as $lock) {
            $lock->get();
        }
        for ($i = 0; $i < 5; $i++) {
            $this->postJson("/app/assistant/chats/{$this->chat->id}/messages", ['message' => 'Hi', 'companies' => ['OpenRouter', 'Anthropic', 'OpenAI']])->assertStatus(503);
        }
        foreach ($taken as $lock) {
            $lock->release();
        }

        expect(sendMany(5, $this->chat->user_id))->toBe(3)
            ->and(Cache::lock("ai-customers:person:{$this->olga->id}:0", 1)->get())->toBeTrue()->and(Cache::lock("ai-customers:owner:{$this->olga->id}:0", 1)->get())->toBeTrue();
        config(['ai-assistant.customers.per_minute' => 10, 'ai-assistant.customers.at_once' => 5]);
        Cache::flush();
    });

    it('looks at no more than a few tries for each message of a minute', function () {
        config(['ai-assistant.customers.per_minute' => 1]);
        $try = fn (): int => $this->postJson("/app/assistant/chats/{$this->chat->id}/messages", ['message' => 'Hi', 'companies' => []])->status();
        $answers = array_map(fn (): int => $try(), range(1, 8));
        $asked = 0;
        DB::listen(function ($query) use (&$asked): void {
            $asked += (int) str_contains($query->sql, 'ai_customer_');
        });

        expect($answers)->toBe([409, 409, 409, 409, 409, 409, 429, 429])->and($try())->toBe(429)->and($asked)->toBe(0);
        config(['ai-assistant.customers.per_minute' => 10]);
        Cache::flush();
    });

    /** How many of these messages are taken. */
    function sendMany(int $messages, int $user = 1): int
    {
        $taken = 0;
        for ($i = 0; $i < $messages; $i++) {
            try {
                Turn::count($user);
                $taken++;
            } catch (NotNow) {
            }
        }

        return $taken;
    }

    it('counts the messages of a person', function () {
        config(['ai-assistant.customers.per_minute' => 2]);
        CustomerAgent::fake(['One.', 'Two.']);
        ask($this->chat);
        ask($this->chat);

        expect($this->postJson("/app/assistant/chats/{$this->chat->id}/messages", ['message' => 'Hi', 'companies' => ['OpenRouter', 'Anthropic', 'OpenAI']])->assertStatus(429)->json('why'))->toBe('slow');
        config(['ai-assistant.customers.per_minute' => 10]);
    });

    it('takes no message too many when others come in between', function () {
        // One that is halfway lets a second one in, and that one two more.
        $store = new class extends ArrayStore
        {
            /** @var list<int> */
            public array $between = [1, 2];

            public int $taken = 0;

            public function send(int $messages): void
            {
                $this->taken += sendMany($messages);
            }

            public function add(string $key, mixed $value, int $seconds): bool
            {
                $isNew = $this->get($key) === null && $this->put($key, $value, $seconds);
                $isNew && ! str_ends_with($key, ':timer') && $this->send(array_shift($this->between) ?? 0);

                return $isNew;
            }

            public function put($key, $value, $seconds): bool
            {
                $value === 1 && $this->send(array_shift($this->between) ?? 0);

                return parent::put($key, $value, $seconds);
            }

            public function lock($name, $seconds = 0, $owner = null): Lock
            {
                $this->send(array_shift($this->between) ?? 0);

                return parent::lock($name, $seconds, $owner);
            }
        };
        Cache::extend('between', fn () => Cache::repository($store));
        config(['cache.stores.between' => ['driver' => 'between'], 'cache.default' => 'between', 'ai-assistant.customers.per_minute' => 4]);
        app()->forgetInstance(RateLimiter::class);
        Facade::clearResolvedInstance(RateLimiter::class);

        $store->send(3);

        expect($store->between)->toBe([])->and($store->taken)->toBe(4);
        config(['ai-assistant.customers.per_minute' => 10]);
    });

    it('takes messages again after a minute, and not before', function () {
        config(['ai-assistant.customers.per_minute' => 2]);
        $this->freezeSecond();
        expect(sendMany(3))->toBe(2)->and(sendMany(3, user: 2))->toBe(2);
        $this->travel(59)->seconds();
        expect(sendMany(1))->toBe(0);
        $this->travel(1)->seconds();
        expect(sendMany(3))->toBe(2);
        $this->travelBack();
        config(['ai-assistant.customers.per_minute' => 10]);
    });

    it('keeps its places while it is at work, however long each part takes', function () {
        CustomerAgent::fake([new ToolCall('1', 'careless', []), new ToolCall('2', 'careless', []), 'Done.']);
        $busy = [];
        Careless::$does = function () use (&$busy) {
            $this->travel(100)->seconds(); // A place lasts for 150.
            $busy[] = begins($this->olga, $this->a, $this->chat);
        };

        expect(ask($this->chat)[0])->toBe('Done.')->and($busy)->toBe(array_fill(0, 2, 'An answer is still being written in this chat. Wait until it is done.'));
        $this->travelBack();
    });

    it('keeps them while words come in slowly', function () {
        $turn = Turn::begin($this->chat);
        $meter = app()->make(StepMeter::class, ['conversation' => $this->chat->id, 'chain' => app(CustomerSettings::class)->chain(), 'turn' => $turn]);
        $says = function (): Generator {
            for ($i = 0; $i < 4; $i++) {
                yield new TextDelta('1', '1', 'word ', 0);
                $this->travel(100)->seconds();
            }
        };
        Panels::run('customer', function () use ($meter, $says): void {
            $step = new PendingStep(0, false, 'ai-assistant-0', 'anthropic/claude-haiku-5.5', 'Be short.', [], [], null, new TextGenerationOptions(maxTokens: 100));
            iterator_to_array($meter->handle($step, fn (): StepResult => new StepResult($says())), false);
        });

        expect(begins($this->olga, $this->a, $this->chat))->toBeString()->and($turn->renew())->toBeTrue();
        $turn->end();
        $this->travelBack();
    });

    it('stops before its next step when it lost a place, and says so', function () {
        CustomerAgent::fake([new ToolCall('1', 'careless', []), 'Never.']);
        $next = null;
        Careless::$does = function () use (&$next) {
            $this->travel(151)->seconds();
            $next = begins($this->olga, $this->a, $this->chat);
        };

        $parts = ask($this->chat)[1];
        expect(collect($parts)->firstWhere('type', 'data-stopped')['data']['message'])->toBe('This took longer than expected, so the answer ends here. Ask again.')
            ->and(ledger())->toHaveCount(1)->and($next)->toBeInstanceOf(Turn::class)
            ->and(begins($this->olga, $this->a, $this->chat))->toBeString(); // It took nothing from the one that has it now.
        $next->end();
        $this->travelBack();
    });

    it('lasts for a whole answer with a cache that can\'t renew a lock', function () {
        Cache::extend('plain', fn () => Cache::repository(new class extends ArrayStore
        {
            public function lock($name, $seconds = 0, $owner = null): Lock
            {
                return new CacheLock($this, $name, $seconds, $owner);
            }
        }));
        config(['cache.stores.plain' => ['driver' => 'plain'], 'cache.default' => 'plain']);
        $turn = Turn::begin($this->chat);
        $this->travel(Turn::MAX_SECONDS + 100)->seconds();
        expect($turn->renew())->toBeTrue()->and(begins($this->olga, $this->a, $this->chat))->toBeString();
        $this->travel(60)->seconds();
        expect($last = begins($this->olga, $this->a, $this->chat))->toBeInstanceOf(Turn::class);
        $last->end();
        $this->travelBack();
    });

    it('ends an answer that takes too long, before its next step', function () {
        CustomerAgent::fake([new ToolCall('1', 'careless', []), 'Never.']);
        Careless::$does = function () {
            $this->travel(11)->minutes();
        };

        expect(stopped(ask($this->chat)[1]))->toBe('long')->and(ledger())->toHaveCount(1);
        $this->travelBack();
    });
}
