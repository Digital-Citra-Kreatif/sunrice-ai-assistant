<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\Route;
use Sunrice\Admin\Assets\PluginBundle;
use Sunrice\Admin\BasePlugin;
use Sunrice\Admin\Exceptions\PanelMisconfigured;
use Sunrice\Admin\Navigation\NavigationItem;
use Sunrice\Admin\Panel;
use Sunrice\Admin\Permissions\Permission;
use Sunrice\AiAssistant\Http\Controllers\AttachmentController;
use Sunrice\AiAssistant\Http\Controllers\ChangeController;
use Sunrice\AiAssistant\Http\Controllers\ChatController;
use Sunrice\AiAssistant\Http\Controllers\ConfirmationController;
use Sunrice\AiAssistant\Http\Controllers\ConversationController;
use Sunrice\AiAssistant\Http\Controllers\LogController;
use Sunrice\AiAssistant\Http\Controllers\UsageController;
use Sunrice\AiAssistant\Http\Middleware\KeepChatsPrivate;
use Sunrice\AiAssistant\Settings\AssistantSettings;
use Sunrice\Cms\CmsPlugin;
use Sunrice\Commerce\CommercePlugin;

/**
 * The AI assistant in the admin, added after the store in the app's panel provider:
 *
 *     $panel->plugin(CmsPlugin::make())->plugin(CommercePlugin::make())->plugin(AiAssistantPlugin::make());
 *
 * AI assistant (the chat), and under Administration its request log and usage.
 */
final class AiAssistantPlugin extends BasePlugin
{
    public const ID = 'ai-assistant';

    public function id(): string
    {
        return self::ID;
    }

    /** @return list<string> */
    public function requires(): array
    {
        foreach (['sunrice/cms' => CmsPlugin::class, 'sunrice/commerce' => CommercePlugin::class] as $package => $plugin) {
            if (! class_exists($plugin)) {
                throw new PanelMisconfigured("The AI assistant for staff works on a store and needs {$package}, which isn't installed: run \"composer require {$package}\", or take AiAssistantPlugin off the panel.");
            }
        }

        return [CmsPlugin::ID, CommercePlugin::ID];
    }

    public function register(Panel $panel): void
    {
        $panel->permissions(
            Permission::make(Permissions::USE, 'Use the AI assistant', 'AI assistant')->short('Use'),
            Permission::make(Permissions::LOGS, 'View the AI assistant\'s request log and usage', 'AI assistant')->short('Logs'),
            Permission::make(Permissions::PRODUCTS, 'Let the AI assistant change products', 'AI assistant')->short('Products'),
            Permission::make(Permissions::CONTENT, 'Let the AI assistant change content (entries, globals)', 'AI assistant')->short('Content'),
            Permission::make(Permissions::LAYOUT, 'Let the AI assistant change layout: menus, templates and styles', 'AI assistant')->short('Layout'),
            Permission::make(Permissions::SETTINGS, 'Let the AI assistant change settings and switch store modules', 'AI assistant')->short('Settings'),
            Permission::make(Permissions::ORDERS, 'Let the AI assistant change orders, record refunds and review payments (each asks first)', 'AI assistant')->short('Orders'),
            Permission::make(Permissions::PROMOTIONS, 'Let the AI assistant change vouchers, flash sales and pricing rules', 'AI assistant')->short('Promotions'),
            Permission::make(Permissions::OTHER, 'Let the AI assistant make other changes: records, blueprints, actions and other plugins\' tools', 'AI assistant')->short('Other'),
        );
        $panel->privilegedPermissions(Permissions::LOGS, Permissions::LAYOUT, Permissions::SETTINGS, Permissions::ORDERS, Permissions::OTHER);

        $panel->settings(AssistantSettings::class);

        // AI assistant, with Chat, Log and Usage under it; shown when one of them is.
        $panel->navigation(
            NavigationItem::make('ai-assistant')->label('AI assistant')->url('ai-assistant')->icon('bot')->sort(2)
                ->visible(fn (Authorizable $user): bool => $user->can(Permissions::USE) || $user->can(Permissions::LOGS)),
            NavigationItem::make('ai-assistant.chat')->label('Chat')->url('ai-assistant')->icon('message-square')->parent('ai-assistant')->sort(1)
                ->permission(Permissions::USE),
            NavigationItem::make('ai-assistant.logs')->label('Log')->url('ai-assistant/logs')->icon('history')->parent('ai-assistant')->sort(2)
                ->permission(Permissions::LOGS),
            NavigationItem::make('ai-assistant.usage')->label('Usage')->url('ai-assistant/usage')->icon('chart-column')->parent('ai-assistant')->sort(3)
                ->permission(Permissions::LOGS),
        );

        $panel->routes(function (): void {
            Route::middleware([KeepChatsPrivate::class, 'can:'.Permissions::USE])->prefix('ai-assistant')->name('ai-assistant.')->group(function (): void {
                Route::get('/', [ConversationController::class, 'page'])->name('index');
                Route::get('c/{conversation}', [ConversationController::class, 'page'])->name('conversation')->where('conversation', '[0-9a-fA-F-]{36}');
                Route::post('chat', ChatController::class)->name('chat');
                Route::post('attachments', [AttachmentController::class, 'store'])->name('attachments.store');
                Route::get('attachments/{attachment}', [AttachmentController::class, 'show'])->name('attachments.show')->where('attachment', '[0-9a-fA-F-]{36}');
                Route::get('conversations', [ConversationController::class, 'index'])->name('conversations.index');
                Route::get('conversations/{conversation}', [ConversationController::class, 'show'])->name('conversations.show')->where('conversation', '[0-9a-fA-F-]{36}');
                Route::patch('conversations/{conversation}', [ConversationController::class, 'rename'])->name('conversations.rename')->where('conversation', '[0-9a-fA-F-]{36}');
                Route::post('changes/{change}/undo', [ChangeController::class, 'undo'])->name('changes.undo')->whereNumber('change');
                Route::get('confirmations/{confirmation}/code', [ConfirmationController::class, 'code'])->name('confirmations.code')->where('confirmation', '[0-9a-f]{40}');
                Route::post('confirmations/{confirmation}/approve', [ConfirmationController::class, 'approve'])->name('confirmations.approve')->where('confirmation', '[0-9a-f]{40}');
                Route::post('confirmations/{confirmation}/cancel', [ConfirmationController::class, 'cancel'])->name('confirmations.cancel')->where('confirmation', '[0-9a-f]{40}');
            });
            Route::middleware([KeepChatsPrivate::class, 'can:'.Permissions::LOGS])->prefix('ai-assistant')->name('ai-assistant.')->group(function (): void {
                Route::get('logs', [LogController::class, 'index'])->name('logs.index');
                Route::get('logs/{assistantRequest}', [LogController::class, 'show'])->name('logs.show')->whereNumber('assistantRequest');
                Route::get('usage', UsageController::class)->name('usage');
            });
        });

        $panel->bundle(PluginBundle::make(self::ID)->named('Sunrice AI Assistant')
            ->publishedFrom(dirname(__DIR__).'/dist', public_path('vendor/ai-assistant'))
            ->module('admin.js')->style('admin.css')->pages('AiAssistant/'));
    }
}
