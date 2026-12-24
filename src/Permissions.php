<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant;

/**
 * The assistant's permissions. Using it needs USE; each kind of change
 * needs its area's permission as well as the admin's own permission for
 * that change in Commerce, the CMS or the panel (the tools run as the admin).
 */
final class Permissions
{
    public const USE = 'ai-assistant.use';

    public const LOGS = 'ai-assistant.logs.view';

    public const PRODUCTS = 'ai-assistant.edit.products';

    public const CONTENT = 'ai-assistant.edit.content';

    public const LAYOUT = 'ai-assistant.edit.layout';

    public const SETTINGS = 'ai-assistant.edit.settings';

    public const ORDERS = 'ai-assistant.edit.orders';

    public const PROMOTIONS = 'ai-assistant.edit.promotions';

    /** Records, blueprints, actions, and changing tools other plugins add. */
    public const OTHER = 'ai-assistant.edit.other';

    /** Switch it on and off for staff (Settings → AI assistant); the panel registers it with the section. */
    public const SWITCH = 'ai-assistant.settings.ai-assistant';

    /** Area key => permission. */
    public const AREAS = [
        'products' => self::PRODUCTS,
        'content' => self::CONTENT,
        'layout' => self::LAYOUT,
        'settings' => self::SETTINGS,
        'orders' => self::ORDERS,
        'promotions' => self::PROMOTIONS,
        'other' => self::OTHER,
    ];

    public static function forArea(string $area): string
    {
        return self::AREAS[$area] ?? throw new \InvalidArgumentException("Unknown area [{$area}].");
    }
}
