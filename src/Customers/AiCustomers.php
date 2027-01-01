<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Sunrice\Account\Events\Anonymized;
use Sunrice\Admin\Assets\PluginBundle;
use Sunrice\Admin\Exceptions\PanelMisconfigured;
use Sunrice\Admin\Panel;
use Sunrice\Saas\Facades\Saas;
use Sunrice\Saas\Limits\Override;
use Sunrice\Saas\Plans\Product;

/**
 * The assistant for the customers of a multi-tenant app. The staff side is
 * added in the app's own panel provider:
 *
 *     return AiCustomers::staff(Saas::staff($panel->path('admin')));
 *
 * and the customer side in its CustomerPanelProvider, with CustomerAssistantPlugin.
 */
final class AiCustomers
{
    /** What a plan includes, next to an amount of credits (CreditLedger::AMOUNT). */
    public const FEATURE = 'ai_assistant';

    /** In multi-tenant only, as Saas::staff() does. Without sunrice/saas there are no customers. */
    public static function staff(Panel $panel): Panel
    {
        return self::exist() ? $panel->plugin(CustomerAssistantStaffPlugin::make()) : $panel;
    }

    /** Whether this app has customers at all. */
    public static function exist(): bool
    {
        return class_exists(Saas::class) && Saas::multiTenant();
    }

    /** Whether `migrate` has made what the page with their use reads. Until then it isn't there. */
    public static function hasTables(): bool
    {
        return Schema::hasTable('ai_customer_usage') && Schema::hasTable('ai_customer_requests');
    }

    /** The first and last tables created by the customer migration. */
    public static function hasChatTables(): bool
    {
        return Schema::hasTable('ai_customer_conversations') && Schema::hasTable('ai_customer_workspaces');
    }

    /** @internal */
    public static function requireSaas(string $plugin): void
    {
        if (! class_exists(Saas::class)) {
            throw new PanelMisconfigured("The AI assistant for customers works in a multi-tenant app and needs sunrice/saas, which isn't installed: run \"composer require sunrice/saas\", or take {$plugin} off the panel.");
        }
    }

    /**
     * What the first of the two plugins declares for both, once for each app.
     * So an app without them has nothing of it.
     *
     * @internal
     */
    public static function declare(): void
    {
        if (app()->bound(self::class)) {
            return;
        }
        app()->instance(self::class, new self);
        Saas::feature(self::FEATURE, 'AI assistant');
        Saas::amount(CreditLedger::AMOUNT, 'AI credits', fn (int $owner, CarbonImmutable $since): int => self::hasTables() ? app(CreditLedger::class)->used($owner, $since) : 0);
        Event::listen('eloquent.saved: '.Product::class, fn (Product $product) => TooFewCredits::inPlan($product));
        Event::listen('eloquent.saved: '.Override::class, fn (Override $own) => TooFewCredits::forOne($own));
        Event::listen('eloquent.retrieved: *', fn (string $event, array $payload) => ScopeGuard::look($payload[0]));
        Event::listen(Anonymized::class, fn (Anonymized $event) => self::hasChatTables() && app(Cleanup::class)->forget((int) $event->profile->user_id));
        // Of any model, as an app can extend the one of the panel. One that is only put in the trash still exists.
        Event::listen('eloquent.deleted: *', function (string $event, array $payload): void {
            [$user, $class] = [$payload[0], app(Panel::class)->getUserModel()];
            $user instanceof $class && ! $user->exists && self::hasChatTables() && app(Cleanup::class)->forget((int) $user->getKey());
        });
    }

    /** @internal the pages of both plugins */
    public static function bundle(): PluginBundle
    {
        return PluginBundle::make('ai-customers')->named('Sunrice AI Assistant for customers')
            ->publishedFrom(dirname(__DIR__, 2).'/dist', public_path('vendor/ai-assistant'))
            ->module('admin.js')->style('admin.css')->pages('AiCustomers/');
    }
}
