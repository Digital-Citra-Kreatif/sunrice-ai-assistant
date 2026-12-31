<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Sunrice\Admin\Exceptions\PanelMisconfigured;
use Sunrice\Admin\Panel;
use Sunrice\AiAssistant\AiAssistantPlugin;
use Sunrice\AiAssistant\Customers\AiCustomers;
use Sunrice\AiAssistant\Customers\CustomerAssistantPlugin;
use Sunrice\AiAssistant\Customers\CustomerAssistantStaffPlugin;
use Sunrice\AiAssistant\Models\AssistantRequest;
use Sunrice\Cms\CmsPlugin;
use Sunrice\Commerce\CommercePlugin;
use Sunrice\Saas\Facades\Saas;

it('starts, migrates and opens the panel', function () {
    expect(Schema::hasTable('ai_assistant_requests'))->toBeTrue()
        ->and(Schema::hasTable('agent_conversations'))->toBeTrue()
        ->and(Schema::hasTable('cms_entries'))->toBeFalse();

    superAdmin();
    $this->get('/admin')->assertOk();
});

it('adds nothing to a panel without the plugin', function () {
    $ours = fn (string $name): bool => str_contains($name, 'ai-assistant');

    expect(array_filter(array_keys(app(Panel::class)->getPermissions()), $ours))->toBe([])
        ->and(array_filter(array_keys(app(Panel::class)->getSettings()), $ours))->toBe([])
        ->and(array_filter(array_keys(Route::getRoutes()->getRoutesByName()), $ours))->toBe([]);
});

it('cleans up old requests', function () {
    AssistantRequest::query()->create(['status' => 'ok'])->forceFill(['created_at' => now()->subDays(91)])->save();
    $kept = AssistantRequest::query()->create(['status' => 'ok']);

    $this->artisan('ai-assistant:prune')->assertSuccessful();

    expect(AssistantRequest::query()->pluck('id')->all())->toBe([$kept->id]);
});

it('says which package the assistant for staff misses', function () {
    $panel = Panel::make()->path('other')->plugin(AiAssistantPlugin::make());

    expect(fn () => $panel->boot())->toThrow(PanelMisconfigured::class, 'needs sunrice/cms, which isn\'t installed: run "composer require sunrice/cms"');
})->skip(fn (): bool => class_exists(CmsPlugin::class) || class_exists(CommercePlugin::class), 'The CMS and Commerce are installed.');

it('has no customers without sunrice/saas, and says so to who adds the plugin for them', function () {
    $panel = Panel::make()->path('other');

    expect(AiCustomers::staff($panel))->toBe($panel)->and($panel->hasPlugin(CustomerAssistantStaffPlugin::ID))->toBeFalse()
        ->and(fn () => $panel->plugin(CustomerAssistantPlugin::make())->boot())->toThrow(PanelMisconfigured::class, 'needs sunrice/saas, which isn\'t installed: run "composer require sunrice/saas"');
})->skip(fn (): bool => class_exists(Saas::class), 'sunrice/saas is installed.');

it('translates shared assistant labels without the store', function (string $text, string $translation) {
    expect(__($text, [], 'id'))->toBe($translation);
})->with([
    ['Conversation', 'Percakapan'],
    ['Running', 'Berjalan'],
    ['Something went wrong.', 'Terjadi kesalahan.'],
]);
