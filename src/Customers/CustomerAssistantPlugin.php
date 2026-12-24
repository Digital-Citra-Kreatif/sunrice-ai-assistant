<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Sunrice\Admin\Ai\Tool;
use Sunrice\Admin\BasePlugin;
use Sunrice\Admin\Exceptions\PanelMisconfigured;
use Sunrice\Admin\Navigation\NavigationItem;
use Sunrice\Admin\Panel;
use Sunrice\AiAssistant\Customers\Changes\DescribesChange;
use Sunrice\AiAssistant\Customers\Chat\Chats;
use Sunrice\AiAssistant\Customers\Http\AnswerController;
use Sunrice\AiAssistant\Customers\Http\CardsController;
use Sunrice\AiAssistant\Customers\Http\ChatsController;
use Sunrice\AiAssistant\Customers\Http\InAWorkspace;
use Sunrice\AiAssistant\Customers\Http\WorkspacesController;
use Sunrice\AiAssistant\Http\Middleware\KeepChatsPrivate;
use Sunrice\Saas\CustomerTool;
use Throwable;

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
                Route::get('changes/{card}', [CardsController::class, 'show'])->where('card', '[A-Za-z0-9]{40}')->name('changes.show');
                Route::post('changes/{card}/confirm', [CardsController::class, 'confirm'])->where('card', '[A-Za-z0-9]{40}')->name('changes.confirm');
                Route::post('changes/{card}/cancel', [CardsController::class, 'cancel'])->where('card', '[A-Za-z0-9]{40}')->name('changes.cancel');
                Route::get('workspaces/{workspace}/things', [ChatsController::class, 'things'])->where('workspace', '[0-9]{1,18}')->name('workspaces.things');
                Route::get('workspaces/{workspace}/usage', [WorkspacesController::class, 'usage'])->where('workspace', '[0-9]{1,18}')->name('workspaces.usage');
                Route::get('workspaces', [WorkspacesController::class, 'index'])->name('workspaces.index');
                Route::put('workspaces/{workspace}', [WorkspacesController::class, 'update'])->where('workspace', '[0-9]{1,18}')->name('workspaces.update');
            });
        });
        $panel->bundle(AiCustomers::bundle());
    }

    /**
     * A name that no tool has would leave nothing out, and nobody would notice.
     * Nor would they that a tool isn't offered: that is in the log, once a day.
     */
    public function boot(Panel $panel): void
    {
        app()->booted(function () use ($panel): void {
            $tools = array_map(app(...), $panel->getTools());
            $names = array_map(fn (Tool $tool): string => $tool->name(), $tools);
            $unknown = array_diff($this->left, $names);
            $unknown === [] || throw new PanelMisconfigured('CustomerAssistantPlugin::except() names tools that the panel of customers doesn\'t have: '.implode(', ', $unknown).'.');
            $silent = array_filter($tools, fn (Tool $tool): bool => $tool instanceof CustomerTool && ! in_array($tool->name(), $this->left, true) && ! ScopedCall::isOffered($tool));
            $silent === [] || $this->tell(implode(', ', array_map(fn (Tool $tool): string => $tool->name(), $silent)));
        });
    }

    private function tell(string $tools): void
    {
        try {
            $isNew = Cache::add('ai-customers:not-offered:'.hash('xxh128', $tools), true, now()->addDay());
        } catch (Throwable) {
            return; // An app that is still being set up.
        }
        $isNew && Log::warning("The assistant for customers doesn't offer these tools, which change something: {$tools}. Let them say what they change (".DescribesChange::class.'), or name them in CustomerAssistantPlugin::except(). Tools for members, plans, invoices and accounts are never offered.');
    }
}
