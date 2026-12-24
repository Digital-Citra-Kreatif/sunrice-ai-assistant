<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Route;
use Sunrice\Admin\BasePlugin;
use Sunrice\Admin\Exceptions\PanelMisconfigured;
use Sunrice\Admin\Navigation\NavigationItem;
use Sunrice\Admin\Panel;
use Sunrice\AiAssistant\Customers\Chat\Chats;
use Sunrice\AiAssistant\Customers\Http\AnswerController;
use Sunrice\AiAssistant\Customers\Http\ChatsController;
use Sunrice\AiAssistant\Customers\Http\InAWorkspace;
use Sunrice\AiAssistant\Customers\Http\WorkspacesController;
use Sunrice\AiAssistant\Http\Middleware\KeepChatsPrivate;

/**
 * The assistant in the panel of customers, in the app's CustomerPanelProvider:
 *
 *     $panel->aiAccess()->tools(ListSites::class)->plugin(CustomerAssistantPlugin::make());
 *
 * Not ready: no release has it until its security review is done.
 */
final class CustomerAssistantPlugin extends BasePlugin
{
    public const ID = 'ai-customers';

    /** @var list<string> */
    private array $left = [];

    private string $about = 'their workspace';

    /** Tools of the panel, by name, that the assistant doesn't get. */
    public function except(string ...$tools): self
    {
        $this->left = array_values([...$this->left, ...$tools]);

        return $this;
    }

    /** What the app is for, in English and as the model reads it: about('their websites and domains'). */
    public function about(string $subject): self
    {
        $this->about = $subject;

        return $this;
    }

    public function subject(): string
    {
        return $this->about;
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
            NavigationItem::make(self::ID.'.chat')->label('AI assistant')->url('assistant')->icon('bot')->sort(195)
                ->visible(fn (Authorizable $user): bool => $user instanceof Authenticatable && app(Chats::class)->concern($user)),
        );
        $panel->routes(function (): void {
            Route::middleware([KeepChatsPrivate::class.':AiCustomers/Private', InAWorkspace::class])->prefix('assistant')->name('assistant.')->group(function (): void {
                Route::get('/', [ChatsController::class, 'index'])->name('index');
                Route::post('chats', [ChatsController::class, 'store'])->name('chats.store');
                Route::get('chats/{chat}', [ChatsController::class, 'show'])->whereUuid('chat')->name('chats.show');
                Route::delete('chats/{chat}', [ChatsController::class, 'destroy'])->whereUuid('chat')->name('chats.destroy');
                Route::post('chats/{chat}/messages', AnswerController::class)->whereUuid('chat')->name('chats.answer');
                Route::get('workspaces/{workspace}/things', [ChatsController::class, 'things'])->where('workspace', '[0-9]{1,18}')->name('workspaces.things');
                Route::get('workspaces/{workspace}/usage', [WorkspacesController::class, 'usage'])->where('workspace', '[0-9]{1,18}')->name('workspaces.usage');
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
