<?php

declare(strict_types=1);

namespace Workbench\App\Providers;

use Sunrice\Account\AccountPlugin;
use Sunrice\Account\Admin\AccountUserResource;
use Sunrice\Admin\Panel;
use Sunrice\Admin\PanelProvider;
use Sunrice\AiAssistant\AiAssistantPlugin;
use Sunrice\Cms\CmsPlugin;
use Sunrice\Commerce\CommercePlugin;

/** The panel of the tests: the CMS, accounts, the store, and the assistant after them. */
final class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel->path('admin')->userResource(AccountUserResource::class)->plugin(CmsPlugin::make())->plugin(AccountPlugin::make())
            ->plugin(CommercePlugin::make())->plugin(AiAssistantPlugin::make());
    }
}
