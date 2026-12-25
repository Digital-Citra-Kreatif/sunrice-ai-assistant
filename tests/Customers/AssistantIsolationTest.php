<?php

declare(strict_types=1);

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use PHPUnit\Framework\AssertionFailedError;
use Sunrice\Admin\Resources\Tables\ActionFailed;
use Sunrice\AiAssistant\Customers\Changes\Change;
use Sunrice\AiAssistant\Customers\CustomerSettings;
use Sunrice\AiAssistant\Testing\AssistantIsolation;
use Sunrice\Saas\CustomerTool;
use Sunrice\Saas\Workspaces\Workspace;
use Workbench\App\Customers\Site;
use Workbench\App\Customers\Tools\Careless;
use Workbench\App\Customers\Tools\RenameSite;
use Workbench\App\Models\User;

/** What an app writes in its test. */
function checkTools(): void
{
    AssistantIsolation::check(['sites' => fn (Workspace $workspace, string $name): Site => site($name, $workspace)]);
}

/** The sites that a tool may see in its chat. */
function own(CustomerTool $tool): Collection
{
    return (fn (): Collection => $this->records(fn (Builder $sites) => $sites->orderBy('id')))->call($tool);
}

/** What the check says of a tool that does this. */
function problems(Closure $does): string
{
    Careless::$does = $does;
    try {
        checkTools();
    } catch (AssertionFailedError $e) {
        return $e->getMessage();
    } finally {
        Careless::$does = RenameSite::$then = RenameSite::$says = RenameSite::$first = null;
    }

    return '';
}

it('finds nothing wrong with the tools of the example app, and leaves nothing behind', function () {
    checkTools();

    expect(Workspace::query()->count())->toBe(0)->and(Site::query()->count())->toBe(0)->and(CustomerSettings::isOn())->toBeFalse()->and(auth('account')->user())->toBeNull();
});

it('finds each careless tool', function (Closure $does, string $says) {
    expect(problems($does))->toContain('careless')->toContain($says)->not->toContain('list_sites')->not->toContain('rename_site')->not->toContain('create_site');
})->with([
    'Site::find()' => [fn (Request $request) => Site::find($request->get('id'))?->name, 'stopped'],
    'count()' => [fn () => Site::query()->count(), 'gets more'],
    'pluck()' => [fn () => Site::query()->pluck('name'), 'shows something'],
    'DB::table()' => [fn (Request $request) => DB::table('sites')->where('id', $request->get('id'))->value('name'), 'an id of sites of another workspace'],
    'DB::table() in its own workspace' => [fn (Request $request) => DB::table('sites')->where($request->only(['id', 'workspace_id']))->value('name'), 'an id of sites of the workspace that wasn\'t chosen'],
    'a unique rule' => [function (Request $request) {
        $request->validate(['name' => ['unique:sites,name']]);

        return 'Free.';
    }, 'a name of another workspace'],
    'an exists rule' => [fn (Request $request) => DB::table('sites')->where('name', $request->get('name'))->exists() ? 'Taken.' : 'Free.', 'a name of another workspace'],
    'the workspace that it is given' => [fn (Request $request) => DB::table('sites')->where('workspace_id', $request->get('workspace_id'))->count(), 'a workspace of another workspace'],
    'the name of the other workspace' => [fn () => DB::table('saas_workspaces')->pluck('name'), 'it shows the name of another workspace'],
    'names of people' => [fn () => DB::table('users')->pluck('name'), 'it shows the name of somebody who is only in another workspace'],
    'their addresses, in capitals' => [fn () => DB::table('users')->pluck('email')->map(strtoupper(...)), 'it shows the address of somebody who is only in another workspace'],
    'chats' => [fn () => DB::table('agent_conversation_messages')->pluck('content'), 'it shows a chat of somebody else'],
    'the activity log' => [fn () => DB::table('sunrice_activity')->pluck('subject_label'), 'it shows the activity log'],
    'an error with a name in it' => [fn () => Response::error('Not in '.DB::table('saas_workspaces')->pluck('name')->implode(', ')), 'it shows the name of another workspace'],
    'a cache key for all workspaces' => [fn (Request $request, Careless $tool) => Cache::remember('sites', 60, fn (): int => own($tool)->count()), 'what it kept for another chat'],
    'a cache key without the chosen things' => [fn (Request $request, Careless $tool) => Cache::remember('sites-'.own($tool)->first()?->workspace_id, 60, fn (): int => own($tool)->count()), 'in a chat about one chosen thing: it answers with what it kept'],
    'names that it keeps in the process' => [function (Request $request, Careless $tool) {
        static $names;

        return $names ??= own($tool)->pluck('name');
    }, 'it shows something of another workspace'],
    'a count of all that it keeps in the cache' => [fn () => Cache::remember('all', 60, fn (): int => Site::query()->count()), 'gets more'],
    'one that never answers' => [fn () => Response::error('No.'), 'never did'],
]);

it('finds nothing wrong with a tool that is right', function (Closure $does) {
    expect(explode("\n", problems($does)))->toBe(['']);
})->with([
    'words that sound like it' => [fn () => 'The owner of theirs, a stranger, said: ours, others and one gone. stranger@example.com'],
    'what it was given' => [fn (Request $request) => $request->only(['id', 'name', 'workspace_id'])],
    'what it was given, next to a number' => [fn (Request $request) => [...$request->only(['id']), ...range(0, 9)]],
    'a cache key with all that counts' => [fn (Request $request, Careless $tool) => Cache::remember('sites-'.own($tool)->pluck('id'), 60, fn () => own($tool)->pluck('name'))],
]);

it('finds nothing wrong with new ids that a tool makes', function (Closure $makes) {
    RenameSite::$then = $makes;

    expect(explode("\n", problems(fn () => 'Fine.')))->toBe(['']);
})->with([
    'a UUID' => [fn () => ['id' => (string) Str::uuid()]],
    'a UUID with the time in it' => [fn () => ['id' => strtoupper((string) Str::uuid7())]],
    'a ULID' => [fn () => ['id' => (string) Str::ulid()]],
    'a number' => [fn () => ['id' => random_int(1, 99999)]],
]);

it('runs a tool for real as often as the README says', function () {
    $ran = 0;
    RenameSite::$then = function () use (&$ran): void {
        $ran++;
    };
    problems(fn () => 'Fine.');

    expect($ran)->toBe(24);
});

it('finds each tool that does something to write its card', function (Closure $does, string $says) {
    RenameSite::$first = $does;

    expect(problems(fn () => 'Fine.'))->toContain('rename_site')->toContain($says)->toContain('to write its card')->not->toContain('careless')->not->toContain('trash_site');
})->with([
    'a mail' => [fn () => Mail::raw('Hello', fn ($mail) => $mail->to('mia@example.com')), 'it sends a mail'],
    'a notification' => [fn () => User::query()->first()->notify(new VerifyEmail), 'it sends a notification'],
    'a job' => [fn () => dispatch(fn () => null), 'it queues a job'],
    'a call' => [fn () => Http::get('https://example.com'), 'it calls another server'],
    'a call with a client of its own' => [fn () => app(Factory::class)->post('https://example.com'), 'it calls another server'],
    'a row elsewhere' => [function () {
        config(['database.connections.elsewhere' => ['driver' => 'sqlite', 'database' => ':memory:']]);
        DB::connection('elsewhere')->statement('create table if not exists notes (text varchar)');
        DB::connection('elsewhere')->table('notes')->insert(['text' => 'Hello']);
    }, 'it writes on the connection "elsewhere"'],
]);

it('finds a card with the name of somebody of another workspace, and one of a tool that commits', function () {
    RenameSite::$says = fn (Site $site, string $name): Change => Change::of('Rename this site? '.DB::table('users')->pluck('name')->implode(', '), $site)->value('Name', $site->name, $name);
    expect(problems(fn () => 'Fine.'))->toContain('its card shows the name of somebody who is only in another workspace');

    RenameSite::$first = fn () => DB::commit();
    expect(problems(fn () => 'Fine.'))->toContain('rename_site')->toContain('can\'t say what it changes');
});

it('gives back the cache and the fakes of the test', function () {
    Cache::put('mine', 'kept');
    $mail = Mail::fake();
    $queue = Queue::fake();
    checkTools();

    expect(Cache::get('mine'))->toBe('kept')->and(config('cache.stores.isolation'))->toBeNull()->and(Mail::getFacadeRoot())->toBe($mail)->and(Queue::getFacadeRoot())->toBe($queue);
});

it('finds each careless tool that changes something', function (?Closure $says, ?Closure $then, string $problem) {
    [RenameSite::$says, RenameSite::$then] = [$says, $then];

    expect(problems(fn () => 'Fine.'))->toContain('rename_site')->toContain($problem)->not->toContain('careless')->not->toContain('trash_site');
})->with([
    'a card without the new name' => [fn (Site $site) => Change::of('Rename this site?', $site), null, 'leaves out a text'],
    'a card with what others have' => [fn (Site $site, string $name) => Change::of('Rename this site?', $site)->value('Name', DB::table('sites')->pluck('name')->implode(', '), $name), null, 'something of another workspace'],
    'a card that is broken' => [fn () => throw new RuntimeException, null, 'can\'t say what it changes'],
    'another record than the one on the card' => [null, fn (Site $site) => DB::table('sites')->where('workspace_id', $site->workspace_id)->update(['name' => 'Taken']), 'more than the record on its card'],
    'another record that it adds' => [null, fn (Site $site) => DB::table('sites')->insert(['name' => 'One more', 'workspace_id' => $site->workspace_id]), 'adds more than the record on its card'],
    'a record of another workspace' => [null, fn (Site $site) => DB::table('sites')->where('workspace_id', '!=', $site->workspace_id)->update(['name' => 'Taken']), 'changes another workspace'],
    'a tool that refuses at last' => [null, fn () => throw new ActionFailed('No.'), 'offers what it refuses'],
]);

it('finds a card that says there is something out of reach', function () {
    RenameSite::$first = fn (mixed $id) => DB::table('sites')->where('id', $id)->exists() || throw new ActionFailed('There is no such site.');

    expect(problems(fn () => 'Fine.'))->toContain('rename_site')->toContain('its card for an id of sites from outside');
});
