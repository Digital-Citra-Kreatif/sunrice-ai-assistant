<?php

declare(strict_types=1);

namespace Workbench\App\Customers;

use Sunrice\Admin\Panel;
use Sunrice\AiAssistant\Customers\CustomerAssistantPlugin;
use Sunrice\Saas\CustomerPanelProvider;
use Workbench\App\Customers\Tools\ArchiveSite;
use Workbench\App\Customers\Tools\Careless;
use Workbench\App\Customers\Tools\CreateSite;
use Workbench\App\Customers\Tools\LeftOut;
use Workbench\App\Customers\Tools\ListSites;
use Workbench\App\Customers\Tools\RenameSite;
use Workbench\App\Customers\Tools\TrashSite;

final class CustomerPanel extends CustomerPanelProvider
{
    protected function configure(Panel $panel): void
    {
        $panel->path('app')->brand('Acme')->resources(SiteResource::class)
            ->aiAccess()->tools(ListSites::class, CreateSite::class, RenameSite::class, TrashSite::class, ArchiveSite::class, Careless::class, LeftOut::class)
            ->plugin(CustomerAssistantPlugin::make()->except('left_out'));
    }
}
