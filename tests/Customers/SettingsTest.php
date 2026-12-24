<?php

declare(strict_types=1);

use Laravel\Mcp\Request;
use Sunrice\Admin\Activity\Activity;
use Sunrice\Admin\Panel;
use Sunrice\AiAssistant\Customers\CustomerAssistantStaffPlugin;
use Sunrice\AiAssistant\Customers\CustomerSettings;
use Sunrice\AiAssistant\Tools\McpRegistry;

const FORM = ['enabled' => true, 'tier' => 'paid', 'ceiling' => 5000, 'keepDays' => 90];

function savedSettings(): array
{
    app()->forgetInstance(CustomerSettings::class);

    return app(CustomerSettings::class)->toArray();
}

it('is off until staff turn it on, with a model and a limit they chose', function () {
    expect(CustomerSettings::isOn())->toBeFalse()->and(savedSettings())->toBe(['enabled' => false, 'tier' => null, 'ceiling' => null, 'keepDays' => 90]);
    $this->actingAs(staffMember(CustomerAssistantStaffPlugin::SETTINGS));

    $page = $this->get('/admin/settings/ai-customers')->assertOk()->original->getData()['page']['props'];
    expect($page['values']['tier'])->toBeNull()
        ->and(collect($page['tiers'])->keyBy('key')->map(fn (array $tier): array => [$tier['companies'], $tier['free']])->all())->toBe([
            'general' => [['OpenRouter', 'Meta', 'OpenAI', 'Google'], true],
            'paid' => [['OpenRouter', 'Anthropic', 'OpenAI'], false],
        ]);

    $this->put('/admin/settings/ai-customers', FORM)->assertSessionHasNoErrors();
    expect(savedSettings())->toBe(FORM)->and(CustomerSettings::isOn())->toBeTrue()
        ->and(Activity::query()->where('subject_id', 'ai-customers')->sole()->properties['values']['ceiling'])->toBe(['from' => '(empty)', 'to' => '5000']);
});

it('can not be turned on without a model that works and a limit', function (array $instead, string $error) {
    config(['ai-assistant.tiers.broken' => ['label' => 'Broken', 'provider' => 'openai', 'model' => 'gpt-6.2-sol']]);
    $this->actingAs(staffMember(CustomerAssistantStaffPlugin::SETTINGS));

    $this->put('/admin/settings/ai-customers', [...FORM, ...$instead])->assertSessionHasErrors($error);
    expect(savedSettings()['enabled'])->toBeFalse();
})->with([
    'no model' => [['tier' => null], 'tier'],
    'a model without a key' => [['tier' => 'broken'], 'tier'],
    'an unknown model' => [['tier' => 'nope'], 'tier'],
    'no limit' => [['ceiling' => null], 'ceiling'],
    'a limit of nothing' => [['ceiling' => 0], 'ceiling'],
    'text as a limit' => [['ceiling' => 'unlimited'], 'ceiling'],
    'chats kept for zero days' => [['keepDays' => 0], 'keepDays'],
]);

it('is off when what it needs is gone', function (Closure $lose) {
    openForCustomers();
    expect(CustomerSettings::isOn())->toBeTrue();
    $lose();
    expect(CustomerSettings::isOn())->toBeFalse();
})->with([
    'the setup' => fn () => config(['ai-assistant.enabled' => false]),
    'the switch' => fn () => openForCustomers(['enabled' => false]),
    'the model, with a default one left' => fn () => config(['ai-assistant.tiers.paid' => null]),
    'the key' => fn () => config(['ai-assistant.providers.openrouter.key' => null]),
    'the limit' => fn () => openForCustomers(['ceiling' => null]),
]);

it('is only for staff with its permission, which nobody gets by itself', function () {
    $this->actingAs(staffMember('saas.settings.access'));
    $this->get('/admin/settings/ai-customers')->assertForbidden();
    $this->put('/admin/settings/ai-customers', FORM)->assertForbidden();

    $this->artisan('sunrice:roles')->assertSuccessful();
    $administrator = person('Ana')->assignRole('administrator');
    expect([$administrator->can('sunrice.users.view'), $administrator->can(CustomerAssistantStaffPlugin::SETTINGS)])->toBe([true, false])
        ->and(app(Panel::class)->isPrivilegedPermission(CustomerAssistantStaffPlugin::SETTINGS))->toBeTrue()
        ->and(app(Panel::class)->settingsForAgents())->not->toHaveKey('ai-customers');
});

it('can not be read or changed by an AI agent of staff', function () {
    $this->actingAs(superAdmin());
    openForCustomers();
    $answers = [];
    foreach (app(McpRegistry::class)->classes() as $class) {
        $tool = app($class);
        if (in_array($tool->name(), ['get_settings', 'update_settings'], true)) {
            $answers[$tool->name()] = (string) app()->call([$tool, 'handle'], ['request' => new Request(['section' => 'ai-customers', 'values' => ['ceiling' => 9]])])->content();
        }
    }

    expect(array_keys($answers))->toContain('get_settings', 'update_settings')
        ->and($answers['get_settings'])->not->toContain('5000')->and(savedSettings()['ceiling'])->toBe(5000);
});
