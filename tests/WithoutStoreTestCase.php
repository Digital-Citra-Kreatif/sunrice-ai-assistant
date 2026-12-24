<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\AiServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Sunrice\Admin\AdminServiceProvider;
use Sunrice\AiAssistant\AiAssistantServiceProvider;
use Workbench\App\Models\User;
use Workbench\App\Providers\PanelWithoutStore;

/** An app with the panel and this package, without the CMS and Commerce. */
class WithoutStoreTestCase extends Orchestra
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [AdminServiceProvider::class, AiServiceProvider::class, AiAssistantServiceProvider::class, PanelWithoutStore::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('inertia.testing.ensure_pages_exist', false);
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->app->make('migrator')->path(__DIR__.'/../workbench/database/migrations');
    }
}
