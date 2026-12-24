<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Sunrice\Admin\Ai\CodeBackups;
use Sunrice\Admin\Support\PackageConfig;
use Sunrice\AiAssistant\Agent\Instructions;
use Sunrice\AiAssistant\Agent\ModelChain;
use Sunrice\AiAssistant\Changes\ChangeJournal;
use Sunrice\AiAssistant\Changes\ChangeRecorder;
use Sunrice\AiAssistant\Console\PruneCommand;
use Sunrice\AiAssistant\Console\ResetUsageCommand;
use Sunrice\AiAssistant\Guard\TopicGuard;
use Sunrice\AiAssistant\Limits\UsageLimiter;
use Sunrice\AiAssistant\Support\AssistantContext;
use Sunrice\AiAssistant\Templates\CodeScanner;
use Sunrice\AiAssistant\Templates\PageCheck;
use Sunrice\AiAssistant\Templates\TemplateFiles;
use Sunrice\AiAssistant\Tools\ConfirmationGate;
use Sunrice\AiAssistant\Tools\McpBridge;
use Sunrice\AiAssistant\Tools\McpRegistry;
use Sunrice\AiAssistant\Tools\ToolPolicy;
use Sunrice\AiAssistant\Tools\ToolRegistry;

class AiAssistantServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        $package->name('ai-assistant')
            ->hasCommands([PruneCommand::class, ResetUsageCommand::class]);
    }

    public function packageRegistered(): void
    {
        PackageConfig::merge($this->app, __DIR__.'/../config/ai-assistant.php', 'ai-assistant', whole: ['providers', 'tiers', 'tools']);
        $this->app->singleton(ToolRegistry::class);
        $this->app->singleton(ChangeJournal::class);
        $this->app->bind(ToolPolicy::class);
        $this->app->bind(McpRegistry::class);
        $this->app->bind(ConfirmationGate::class);
        $this->app->scoped(AssistantContext::class);
        $this->app->scoped(ChangeRecorder::class);
        $this->app->bind(ModelChain::class);
        $this->app->bind(TopicGuard::class);
        $this->app->bind(UsageLimiter::class);
        $this->app->bind(McpBridge::class);
        $this->app->bind(TemplateFiles::class);
        $this->app->bind(CodeScanner::class);
        $this->app->bind(PageCheck::class);
        $this->app->bind(Instructions::class);
    }

    public function packageBooted(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadJsonTranslationsFrom(__DIR__.'/../lang');
        // What each tool call changes, kept for undo (ChangeJournal only keeps anything while a call runs).
        Event::listen(['eloquent.created: *', 'eloquent.updated: *', 'eloquent.deleted: *'], function (string $event, array $payload): void {
            if ($this->app->resolved(ChangeJournal::class)) {
                $this->app->make(ChangeJournal::class)->observe($event, $payload);
            }
        });
        $this->publishes([__DIR__.'/../config/ai-assistant.php' => config_path('ai-assistant.php')], 'ai-assistant-config');
        $this->publishes([dirname(__DIR__).'/dist' => public_path('vendor/ai-assistant')], ['ai-assistant-assets', 'laravel-assets']);
        // Sunrice's code_backups tool may put the assistant's backed-up theme files back.
        $this->callAfterResolving(CodeBackups::class, fn (CodeBackups $backups) => $this->app->make(TemplateFiles::class)->restorable($backups));
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command('ai-assistant:prune')->daily()->withoutOverlapping());
    }
}
