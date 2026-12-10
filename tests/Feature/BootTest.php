<?php

declare(strict_types=1);

use Illuminate\Contracts\Auth\Access\Authorizable;
use Sunrice\Admin\Panel;

it('registers its permissions', function () {
    expect(app(Panel::class)->getPermissions())->toHaveKeys([
        'ai-assistant.use', 'ai-assistant.logs.view', 'ai-assistant.edit.products', 'ai-assistant.edit.content', 'ai-assistant.edit.layout', 'ai-assistant.edit.settings',
        'ai-assistant.edit.orders', 'ai-assistant.edit.promotions', 'ai-assistant.edit.other',
    ]);
});

it('groups Chat, Log and Usage under AI assistant in the navigation, each behind its permission', function () {
    $navFor = function (Authorizable $user) {
        $items = [];
        foreach (app(Panel::class)->navigationFor($user) as $group) {
            foreach ($group['items'] as $item) {
                $items[$item['key']] = array_column($item['children'] ?? [], 'key');
            }
        }

        return $items;
    };

    expect($navFor(admin()))->not->toHaveKey('ai-assistant')
        ->and($navFor(admin('ai-assistant.use'))['ai-assistant'] ?? null)->toBe(['ai-assistant.chat'])
        ->and($navFor(admin('ai-assistant.logs.view'))['ai-assistant'] ?? null)->toBe(['ai-assistant.logs', 'ai-assistant.usage'])
        ->and($navFor(admin('ai-assistant.use', 'ai-assistant.logs.view'))['ai-assistant'] ?? null)->toBe(['ai-assistant.chat', 'ai-assistant.logs', 'ai-assistant.usage']);

    $both = $navFor(admin('ai-assistant.use', 'ai-assistant.logs.view'));
    expect($both)->not->toHaveKey('ai-assistant.logs')->not->toHaveKey('ai-assistant.usage');
});
