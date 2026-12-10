<?php

declare(strict_types=1);

use Sunrice\Admin\Panel;

it('registers its permissions', function () {
    expect(app(Panel::class)->getPermissions())->toHaveKeys([
        'ai-assistant.use', 'ai-assistant.logs.view', 'ai-assistant.edit.products', 'ai-assistant.edit.content', 'ai-assistant.edit.layout', 'ai-assistant.edit.settings',
    ]);
});
