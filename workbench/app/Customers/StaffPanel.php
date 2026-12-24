<?php

declare(strict_types=1);

namespace Workbench\App\Customers;

use Sunrice\Admin\Panel;
use Sunrice\Admin\PanelProvider;
use Sunrice\AiAssistant\Customers\AiCustomers;
use Sunrice\Saas\Facades\Saas;

/** The panel of staff in an app with customers, and what the app declares. */
final class StaffPanel extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        Saas::entity('sites', Site::class, 'Sites');

        return AiCustomers::staff(Saas::staff($panel->path('admin')));
    }
}
