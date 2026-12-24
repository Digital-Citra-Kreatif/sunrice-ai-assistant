<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Sunrice\Admin\Exceptions\PanelMisconfigured;
use Sunrice\Admin\Panel;
use Sunrice\AiAssistant\Customers\AiCustomers;
use Sunrice\AiAssistant\Customers\CustomerAssistantPlugin;
use Sunrice\AiAssistant\Customers\CustomerAssistantStaffPlugin;
use Sunrice\Saas\Facades\Saas;

/** Everything the app has that names the assistant for customers. */
function traces(): array
{
    $panel = app(Panel::class);
    $names = [...array_keys($panel->getPermissions()), ...array_keys($panel->getSettings()), ...array_keys(Route::getRoutes()->getRoutesByName()),
        ...array_map(fn ($route): string => $route->uri(), Route::getRoutes()->getRoutes()), ...array_keys(app('config')->get('app.aliases', []))];

    return array_values(array_filter($names, fn (string $name): bool => str_contains($name, 'ai-customers') || str_contains($name, 'assistant')));
}

it('has its pages in multi-tenant', function () {
    expect(traces())->toContain('ai-customers-staff.settings', 'sunrice.admin.settings.ai-customers.edit', 'sunrice.customer.assistant.workspaces.index', 'sunrice.admin.ai-customers.usage')
        ->and(Saas::features())->toHaveKey('ai_assistant', 'AI assistant')
        ->and(app()->bound(AiCustomers::class))->toBeTrue();
});

it('has no route, page, setting or listener in single tenant or without saas', function (bool $withSaas) {
    $this->deploy(multiTenant: false, withSaas: $withSaas);

    expect(traces())->toBe([])->and(app()->bound(AiCustomers::class))->toBeFalse();
    $withSaas && expect(Saas::features())->toBe([]);
    superAdmin();
    $this->get('/admin/settings/ai-customers')->assertNotFound();
    $this->get('/app/assistant/workspaces')->assertNotFound();
    $this->artisan('ai-assistant:prune')->assertSuccessful();
})->with(['single tenant' => true, 'without saas' => false]);

it('says which plugin of saas is missing', function (string $plugin, string $needs) {
    expect(fn () => Panel::make()->path('other')->plugin($plugin::make())->boot())->toThrow(PanelMisconfigured::class, $needs);
})->with([[CustomerAssistantPlugin::class, 'saas-customer'], [CustomerAssistantStaffPlugin::class, 'saas']]);

it('adds the staff side only in multi-tenant', function () {
    $this->deploy(multiTenant: false);
    $panel = Panel::make()->path('other');

    expect(AiCustomers::staff($panel))->toBe($panel)->and($panel->hasPlugin('ai-customers-staff'))->toBeFalse();
});

it('has an Indonesian text for each text of its screens', function () {
    app()->setLocale('id');
    $root = dirname(__DIR__, 2);
    $code = implode("\n", array_map(fn (string $file): string => str_ends_with($file, '.php') ? php_strip_whitespace($file) : (string) file_get_contents($file), [...glob("{$root}/src/Customers/*.php"), ...glob("{$root}/src/Customers/*/*.php"), ...glob("{$root}/resources/js/pages/Customers/*.tsx"), "{$root}/resources/js/components/scope.tsx", "{$root}/resources/js/components/customer-card.tsx"]));
    preg_match_all("/\\b(?:t|__|label|make|amount)\\((?:self::[A-Z]+, |CreditLedger::AMOUNT, )?'((?:[^'\\\\]|\\\\.)*)'/", $code, $found);
    $texts = array_filter(array_unique(array_map(stripslashes(...), $found[1])), fn (string $text): bool => preg_match('/^:?[A-Za-z][^.]* |^[A-Z]/', $text) === 1);

    expect(count($texts))->toBeGreaterThan(30);
    $indonesian = app('translator')->getLoader()->load('id', '*', '*');
    foreach ($texts as $text) {
        expect(array_key_exists($text, $indonesian))->toBeTrue("\"{$text}\" has no Indonesian text.");
        preg_match_all('/:[a-z]+/', $text, $wanted);
        preg_match_all('/:[a-z]+/', __($text), $kept);
        expect(collect($kept[0])->sort()->values()->all())->toBe(collect($wanted[0])->sort()->values()->all());
    }
});
