<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers;

use Sunrice\Admin\BasePlugin;
use Sunrice\Admin\Panel;
use Sunrice\Admin\Permissions\Permission;
use Sunrice\AiAssistant\Customers\Http\SettingsController;

/**
 * What staff see of the assistant for customers. AiCustomers::staff() adds
 * it, in multi-tenant only.
 */
final class CustomerAssistantStaffPlugin extends BasePlugin
{
    public const ID = 'ai-customers-staff';

    public const SETTINGS = self::ID.'.settings';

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
        );
        // It decides who gets the data of customers, and what that costs: the "administrator" of Sunrice Admin waits until someone gives it.
        $panel->defaultRole('administrator', ['!'.self::ID.'.*']);
        $panel->privilegedPermissions(self::SETTINGS);
        // Without `fields`, so an AI agent of staff can't change it.
        $panel->settingsPage(CustomerSettings::key(), CustomerSettings::label(), SettingsController::class, self::SETTINGS);
        $panel->bundle(AiCustomers::bundle());
    }
}
