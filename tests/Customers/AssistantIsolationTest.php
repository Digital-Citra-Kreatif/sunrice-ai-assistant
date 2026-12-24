<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use PHPUnit\Framework\AssertionFailedError;
use Sunrice\Admin\Resources\Tables\ActionFailed;
use Sunrice\AiAssistant\Customers\Changes\Change;
use Sunrice\AiAssistant\Customers\CustomerSettings;
use Sunrice\AiAssistant\Testing\AssistantIsolation;
use Sunrice\Saas\Workspaces\Workspace;
use Workbench\App\Customers\Site;
use Workbench\App\Customers\Tools\Careless;
use Workbench\App\Customers\Tools\RenameSite;

/** What an app writes in its test. */
function checkTools(): void
{
    AssistantIsolation::check(['sites' => fn (Workspace $workspace, string $name): Site => site($name, $workspace)]);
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
    'one that never answers' => [fn () => Response::error('No.'), 'never did'],
]);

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
