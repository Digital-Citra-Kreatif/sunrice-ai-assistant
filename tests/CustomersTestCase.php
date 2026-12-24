<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tests;

use Illuminate\Console\Application as Artisan;
use Illuminate\Database\DatabaseManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\AiServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Spatie\Honeypot\HoneypotServiceProvider;
use Sunrice\Account\AccountServiceProvider;
use Sunrice\Admin\AdminServiceProvider;
use Sunrice\AiAssistant\AiAssistantServiceProvider;
use Sunrice\Saas\SaasServiceProvider;
use Workbench\App\Customers\CustomerPanel;
use Workbench\App\Customers\StaffPanel;
use Workbench\App\Models\User;
use Workbench\App\Providers\PanelWithoutStore;

/**
 * An app with customers (sunrice/saas) and without a store. The tables are
 * made once for the process, and each test rolls back its own transaction.
 */
abstract class CustomersTestCase extends Orchestra
{
    use RefreshDatabase;

    private bool $multiTenant = true;

    private bool $withSaas = true;

    private ?DatabaseManager $database = null;

    /** The app as its next deploy starts it, on the same database and in the same transaction. */
    public function deploy(bool $multiTenant, bool $withSaas = true): void
    {
        $this->database ??= $this->app->make('db');
        [$this->multiTenant, $this->withSaas] = [$multiTenant, $withSaas];
        Artisan::forgetBootstrappers();
        $this->refreshApplication();
    }

    protected function getPackageProviders($app): array
    {
        return $this->withSaas
            ? [AdminServiceProvider::class, HoneypotServiceProvider::class, AccountServiceProvider::class, SaasServiceProvider::class, AiServiceProvider::class, AiAssistantServiceProvider::class, StaffPanel::class, CustomerPanel::class]
            : [AdminServiceProvider::class, HoneypotServiceProvider::class, AccountServiceProvider::class, AiServiceProvider::class, AiAssistantServiceProvider::class, PanelWithoutStore::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('inertia.testing.ensure_pages_exist', false);
        $app['config']->set('hashing.bcrypt.rounds', 4);
        $app['config']->set('database.connections.testing.foreign_key_constraints', true);
        $app['config']->set('sunrice-admin.auth.password_uncompromised', false);
        $app['config']->set('sunrice-saas.multi_tenant', $this->multiTenant);
        // A fake key, so that a model can be chosen. Nothing leaves this machine.
        $app['config']->set('ai-assistant.providers.openrouter.key', 'test-key');
        $app['config']->set('ai-assistant.tiers.paid', ['label' => 'Paid', 'provider' => 'openrouter', 'model' => 'anthropic/claude-haiku-5.5', 'fallbacks' => [['provider' => 'openrouter', 'model' => 'openai/gpt-6.2-sol']]]);
        $app->afterResolving(HttpFactory::class, fn (HttpFactory $http) => $http->preventStrayRequests());
        if ($this->database !== null) {
            $app->extend('db', fn (): DatabaseManager => $this->database);
        }
    }

    /** Not loadMigrationsFrom(): it migrates and rolls back in every test. */
    protected function defineDatabaseMigrations(): void
    {
        $this->app->make('migrator')->path(__DIR__.'/../workbench/database/migrations');
        $this->app->make('migrator')->path(__DIR__.'/../workbench/database/customers');
    }

    /** Testbench would forget the tables of an in-memory database, and make them again for every test. */
    protected function setUpInteractsWithMigrations(): void {}

    protected function tearDownInteractsWithMigrations(): void {}

    protected function tearDown(): void
    {
        $inTransaction = $this->app === null || $this->connectionsToTransact() === [] || DB::connection()->getPdo()->inTransaction();
        parent::tearDown();

        self::assertTrue($inTransaction, 'The test ended its database transaction, so what it wrote stays for the next ones.');
    }
}
