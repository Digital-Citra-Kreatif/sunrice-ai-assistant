<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\Route;
use Sunrice\Admin\BasePlugin;
use Sunrice\Admin\Exceptions\PanelMisconfigured;
use Sunrice\Admin\Navigation\NavigationItem;
use Sunrice\Admin\Panel;
use Sunrice\AiAssistant\Customers\Http\WorkspacesController;
use Sunrice\AiAssistant\Http\Middleware\KeepChatsPrivate;
use Sunrice\Saas\Workspaces\Workspace;

/**
 * The assistant in the panel of customers, in the app's CustomerPanelProvider:
 *
 *     $panel->aiAccess()->tools(ListSites::class)->plugin(CustomerAssistantPlugin::make());
 *
 * Not ready: there is no chat yet, only the switches of a workspace.
 */
final class CustomerAssistantPlugin extends BasePlugin
{
    public const ID = 'ai-customers';

    /** @var list<string> */
    private array $left = [];

    /** Tools of the panel, by name, that the assistant doesn't get. */
    public function except(string ...$tools): self
    {
        $this->left = array_values([...$this->left, ...$tools]);

        return $this;
    }

    /** @return list<string> */
    public function left(): array
    {
        return $this->left;
    }

    public function id(): string
    {
        return self::ID;
    }

    /** @return list<string> */
    public function requires(): array
    {
        AiCustomers::requireSaas('CustomerAssistantPlugin');

        return ['saas-customer'];
    }

    public function register(Panel $panel): void
    {
        AiCustomers::requireSaas('CustomerAssistantPlugin');
        AiCustomers::declare();
        $panel->navigation(
            NavigationItem::make(self::ID.'.workspaces')->label('AI assistant')->url('assistant/workspaces')->icon('bot')->sort(195)
                ->visible(fn (Authorizable $user): bool => CustomerSettings::isOn() && Workspace::query()->where('owner_id', $user->getAuthIdentifier())->exists()),
        );
        $panel->routes(function (): void {
            Route::middleware(KeepChatsPrivate::class.':AiCustomers/Private')->prefix('assistant')->name('assistant.')->group(function (): void {
                Route::get('workspaces', [WorkspacesController::class, 'index'])->name('workspaces.index');
                Route::put('workspaces/{workspace}', [WorkspacesController::class, 'update'])->where('workspace', '[0-9]{1,18}')->name('workspaces.update');
            });
        });
        $panel->bundle(AiCustomers::bundle());
    }

    /** A name that no tool has would leave nothing out, and nobody would notice. */
    public function boot(Panel $panel): void
    {
        app()->booted(function () use ($panel): void {
            $names = array_map(fn (string $tool): string => app($tool)->name(), $panel->getTools());
            $unknown = array_diff($this->left, $names);
            $unknown === [] || throw new PanelMisconfigured('CustomerAssistantPlugin::except() names tools that the panel of customers doesn\'t have: '.implode(', ', $unknown).'.');
        });
    }
}
