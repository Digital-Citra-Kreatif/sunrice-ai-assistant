<?php

declare(strict_types=1);

use Illuminate\Validation\ValidationException;
use Sunrice\Admin\Activity\Activity;
use Sunrice\Admin\Users\Impersonation;
use Sunrice\AiAssistant\Customers\WorkspaceSwitch;
use Sunrice\Saas\Workspaces\Role;
use Workbench\App\Models\User;

function isOn($workspace): bool
{
    return WorkspaceSwitch::of($workspace->refresh())->isOnFor($workspace);
}

it('is turned on by the owner, for each workspace', function () {
    $acme = workspaceWithAssistant();
    WorkspaceSwitch::query()->delete();
    $other = workspaceWithAssistant(name: 'Other');
    expect(isOn($acme))->toBeFalse();

    $this->actingAs($acme->owner, 'account')->put("/app/assistant/workspaces/{$acme->id}", ['on' => true, 'others' => true])->assertSessionHasNoErrors();

    expect(isOn($acme))->toBeTrue()->and(WorkspaceSwitch::of($acme)->others)->toBeTrue()->and(WorkspaceSwitch::of($other)->others)->toBeFalse()
        ->and(Activity::query()->where('subject_type', 'ai-customers')->where('subject_id', (string) $acme->id)->latest('id')->first())
        ->user_name->toBe('Olga')->properties->toBe(['changed' => ['assistant', 'others'], 'values' => ['assistant' => ['from' => 'off', 'to' => 'on'], 'others' => ['from' => 'off', 'to' => 'on']]]);

    $page = $this->get('/app/assistant/workspaces')->assertOk()->original->getData()['page']['props'];
    expect(array_map(fn (array $row): array => [$row['name'], $row['on'], $row['others']], $page['workspaces']['data']))->toBe([['Acme', true, true], ['Other', true, false]])
        ->and($page['companies'])->toBe(['OpenRouter', 'Anthropic', 'OpenAI']);
});

it('is not for anyone else', function (string $who, int $status) {
    $acme = workspaceWithAssistant();
    admit(person('Mia'), $acme);
    admit(person('Ada'), $acme, Role::Admin);
    person('Sam');
    $user = User::query()->firstWhere('name', $who);

    $this->actingAs($user, 'account')->putJson("/app/assistant/workspaces/{$acme->id}", ['on' => false, 'others' => true])->assertStatus($status);
    expect(isOn($acme))->toBeTrue()->and(WorkspaceSwitch::of($acme)->others)->toBeFalse();
    $page = $this->get('/app/assistant/workspaces');
    // Somebody without any workspace has no assistant at all.
    $who === 'Sam' ? $page->assertNotFound() : expect($page->assertOk()->original->getData()['page']['props']['workspaces']['data'])->toBe([]);
})->with([['Mia', 403], ['Ada', 403], ['Sam', 404]]);

it('needs the app and the plan to turn it on, and nothing to turn it off', function (Closure $lose) {
    $acme = workspaceWithAssistant();
    $lose($acme->owner);
    $set = fn (bool $on) => WorkspaceSwitch::set($acme->owner, $acme->id, $on, false);

    $set(false);
    $set(false); // As a second click does.
    expect(isOn($acme))->toBeFalse()->and(fn () => $set(true))->toThrow(ValidationException::class)->and(isOn($acme))->toBeFalse();
})->with([
    'the app' => fn () => openForCustomers(['enabled' => false]),
    'the plan' => fn ($owner) => allow($owner, 'ai_assistant', 0),
]);

it('is off after a transfer until the new owner turns it on', function () {
    $acme = workspaceWithAssistant(others: true);
    admit($mia = person('Mia'), $acme);
    allow($mia, 'ai_assistant', 1);
    allow($mia, 'workspaces', null);
    transfer($acme, $mia);
    expect($acme->owner_id)->toBe($mia->id)->and(isOn($acme))->toBeFalse();

    WorkspaceSwitch::set($mia, $acme->id, true, false);
    expect(isOn($acme))->toBeTrue()->and(WorkspaceSwitch::of($acme)->others)->toBeFalse();
});

it('is off for good after a transfer, also when the workspace goes back', function () {
    $acme = workspaceWithAssistant();
    $olga = $acme->owner;
    admit($mia = person('Mia'), $acme);
    allow($mia, 'workspaces', null);
    transfer($acme, $mia);
    $this->artisan('ai-assistant:prune');
    transfer($acme, $olga);

    expect($acme->owner_id)->toBe($olga->id)->and(isOn($acme))->toBeFalse();
});

it('shows no page of the assistant to someone who uses the panel as somebody else', function () {
    $acme = workspaceWithAssistant();
    superAdmin(); // Olga is staff too: only those can be impersonated.
    $acme->owner->givePermissionTo('sunrice.access');
    $this->post("/admin/users/{$acme->owner_id}/actions/impersonate")->assertSessionHasNoErrors();
    expect(app(Impersonation::class)->active())->toBeTrue();
    $this->withSession([auth('account')->getName() => $acme->owner_id]); // And signed in as a customer in the same browser.

    expect($this->get('/app/assistant/workspaces')->assertForbidden()->original->getData()['page']['component'])->toBe('AiCustomers/Private');
    auth()->shouldUse('web'); // As each request of a browser begins.
    $this->putJson("/app/assistant/workspaces/{$acme->id}", ['on' => false, 'others' => false])->assertForbidden();
    expect(isOn($acme))->toBeTrue();
});
