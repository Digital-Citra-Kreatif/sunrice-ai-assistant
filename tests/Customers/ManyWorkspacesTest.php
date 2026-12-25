<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Sunrice\AiAssistant\Customers\Chat\Chats;
use Sunrice\AiAssistant\Customers\Conversation;
use Sunrice\AiAssistant\Customers\EightQuestions;
use Sunrice\AiAssistant\Customers\WorkspaceSwitch;
use Sunrice\Saas\Workspaces\Workspace;
use Workbench\App\Models\User;

/** What the page of the assistant lists: where a chat can start, and the chats. */
function listed(): array
{
    $props = test()->get('/app/assistant')->assertOk()->original->getData()['page']['props'];

    return [array_column($props['workspaces'], 'name'), collect($props['chats'])->pluck('workspace')->sort()->values()->all()];
}

it('asks for all workspaces at once', function () {
    $counts = [];
    foreach ([1, 5, 15] as $many) {
        $owner = person("Owner of {$many}");
        foreach (range(1, $many) as $i) {
            conversation($owner, workspaceWithAssistant($owner->name, sprintf('W%02d', $i)));
        }
        $this->actingAs($owner, 'account');
        listed(); // What is asked once for the app, such as which tables there are.
        DB::flushQueryLog();
        DB::enableQueryLog();
        expect(listed())->toBe(array_fill(0, 2, array_map(fn (int $i): string => sprintf('W%02d', $i), range(1, $many))));
        $counts[$many] = count(DB::getQueryLog());
        DB::disableQueryLog();
    }

    expect($counts[15])->toBe($counts[1])->and($counts[5])->toBe($counts[1]);
});

it('lists the same as when each workspace is asked alone', function () {
    $mia = person('Mia');
    $in = [];
    foreach (['Open' => true, 'Owner only' => false, 'Off' => true, 'Not used' => true, 'Transferred' => true, 'Not a member' => true, 'In the trash' => true] as $name => $others) {
        $in[$name] = workspaceWithAssistant(name: $name, others: $others);
        $name === 'Not a member' || admit($mia, $in[$name]);
    }
    $in['Without a plan'] = workspaceWithAssistant('Peter', 'Without a plan', others: true);
    admit($mia, $in['Without a plan']);
    allow($in['Without a plan']->owner, 'ai_assistant', 0);
    $in['Her own'] = workspaceWithAssistant('Mia', 'Her own');
    $olga = $in['Open']->owner;
    $shop = site('Shop', $in['Open']);
    foreach ($in as $workspace) {
        conversation($mia, $workspace);
        conversation($olga, $workspace);
    }
    conversation($mia, $in['Open'], ['sites' => [$shop->id]]);
    conversation($mia, $in['Open'], ['sites' => [$shop->id, 999]]);
    WorkspaceSwitch::set($olga, $in['Off']->id, false, true);
    transfer($in['Transferred'], $mia);
    $in['In the trash']->delete();
    DB::table('saas_workspaces')->where('id', $in['Not used']->id)->update(['inactive_reason' => 'limit']);

    $alone = function (User $user): array {
        $of = fn (Workspace $workspace): Conversation => new Conversation(['user_id' => $user->id, 'workspace_id' => $workspace->id, 'things' => null]);

        return [
            Workspace::query()->orderBy('name')->get()->filter(fn (Workspace $workspace): bool => app(EightQuestions::class)->ask($user, $of($workspace)) === null)->pluck('name')->all(),
            Conversation::query()->get()->filter(fn (Conversation $chat): bool => app(EightQuestions::class)->mayRead($user, $chat))
                ->map(fn (Conversation $chat): string => Workspace::query()->findOrFail($chat->workspace_id)->name)->sort()->values()->all(),
        ];
    };
    $this->actingAs($mia, 'account');
    expect(listed())->toBe([['Her own', 'Open'], ['Her own', 'Not used', 'Off', 'Open', 'Open', 'Owner only', 'Transferred', 'Without a plan']])->toBe($alone($mia));
    $this->actingAs($olga, 'account');
    expect(listed())->toBe($alone($olga));

    // The assistant is off: there is only what was there to read.
    openForCustomers(['enabled' => false]);
    expect(listed())->toBe($alone($olga))->and(listed()[0])->toBe([])->and(listed()[1])->not->toBe([]);

    // Nobody reads as somebody else.
    openForCustomers();
    superAdmin(); // Olga is staff too: only those can be impersonated.
    $olga->givePermissionTo('sunrice.access');
    $this->post("/admin/users/{$olga->id}/actions/impersonate")->assertSessionHasNoErrors();
    expect($alone($olga))->toBe([[], []])->and(app(Chats::class)->of($olga))->toBe([])
        ->and(app(EightQuestions::class)->open($olga, Workspace::query()->accessibleTo($olga)->get())->all())->toBe([]);
});
