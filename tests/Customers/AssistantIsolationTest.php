<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use PHPUnit\Framework\AssertionFailedError;
use Sunrice\AiAssistant\Customers\CustomerSettings;
use Sunrice\AiAssistant\Testing\AssistantIsolation;
use Sunrice\Saas\Workspaces\Workspace;
use Workbench\App\Customers\Site;
use Workbench\App\Customers\Tools\Careless;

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
        Careless::$does = null;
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
    'a unique rule' => [function (Request $request) {
        $request->validate(['name' => ['unique:sites,name']]);

        return 'Free.';
    }, 'a name of another workspace'],
    'an exists rule' => [fn (Request $request) => DB::table('sites')->where('name', $request->get('name'))->exists() ? 'Taken.' : 'Free.', 'a name of another workspace'],
    'the workspace that it is given' => [fn (Request $request) => DB::table('sites')->where('workspace_id', $request->get('workspace_id'))->count(), 'a workspace of another workspace'],
    'one that never answers' => [fn () => Response::error('No.'), 'never did'],
]);
