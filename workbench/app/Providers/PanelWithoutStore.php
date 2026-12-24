<?php

declare(strict_types=1);

namespace Workbench\App\Providers;

use Sunrice\Admin\Panel;
use Sunrice\Admin\PanelProvider;

/** The panel of an app without a store: no CMS, no Commerce, and so no assistant for staff. */
final class PanelWithoutStore extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel->path('admin');
    }
}
