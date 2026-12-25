<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers;

use Illuminate\Support\Facades\Route;
use Sunrice\Admin\BasePlugin;
use Sunrice\Admin\Navigation\NavigationItem;
use Sunrice\Admin\Panel;
use Sunrice\Admin\Permissions\Permission;
use Sunrice\AiAssistant\Customers\Http\SettingsController;
use Sunrice\AiAssistant\Customers\Http\UsageController;

/**
 * What staff see of the assistant for customers. AiCustomers::staff() adds
 * it, in multi-tenant only.
 */
final class CustomerAssistantStaffPlugin extends BasePlugin
{
    public const ID = 'ai-customers-staff';

    public const SETTINGS = self::ID.'.settings';

    public const USAGE = self::ID.'.usage';

    public function id(): string
    {
        return self::ID;
    }

    /** @return list<string> */
    public function requires(): array
    {
        AiCustomers::requireSaas('CustomerAssistantStaffPlugin');

        return ['saas'];
    }

    public function register(Panel $panel): void
    {
        AiCustomers::requireSaas('CustomerAssistantStaffPlugin');
        AiCustomers::declare();
        $panel->permissions(
            Permission::make(self::SETTINGS, 'Turn the AI assistant on for customers, and choose its model and limit', 'AI for customers')->short('Settings'),
            Permission::make(self::USAGE, 'See how many AI credits customers use, and what they cost', 'AI for customers')->short('Usage'),
        );
        // It decides who gets the data of customers, and what that costs: the "administrator" of Sunrice Admin waits until someone gives it.
        $panel->defaultRole('administrator', ['!'.self::ID.'.*']);
        $panel->privilegedPermissions(self::SETTINGS, self::USAGE);
        // Without `fields`, so an AI agent of staff can't change it.
        $panel->settingsPage(CustomerSettings::key(), CustomerSettings::label(), SettingsController::class, self::SETTINGS);
        $panel->navigation(NavigationItem::make(self::ID.'.usage')->label('Customer AI usage')->url('ai-customers')->icon('chart-column')->group('SaaS')->permission(self::USAGE)->visible(AiCustomers::hasTables(...)));
        $panel->routes(function (): void {
            Route::get('ai-customers', UsageController::class)->middleware('can:'.self::USAGE)->name('ai-customers.usage');
        });
        $panel->bundle(AiCustomers::bundle());
    }
}
