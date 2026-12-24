<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Mcp\Request;
use Sunrice\Admin\Activity\ActivityLog;
use Sunrice\Admin\Panel;
use Sunrice\AiAssistant\Tools\BridgeResult;
use Sunrice\AiAssistant\Tools\McpBridge;
use Sunrice\Saas\CustomerPanelProvider;
use Sunrice\Saas\CustomerTool;
use Sunrice\Saas\Facades\Saas;
use Throwable;

/**
 * The only way from the assistant of customers to a tool. What a call reaches
 * is what the person may do now, in the workspace of the conversation, and of
 * the things chosen for it. None of that comes from the model or the browser:
 * it is read again here, for every call.
 */
final class ScopedCall
{
    public function __construct(private readonly EightQuestions $questions) {}

    /**
     * @param  string  $conversation  its id
     * @param  array<string, mixed>  $arguments  as the model gave them
     * @param  bool  $confirmed  whether the person confirmed exactly this. Without it only tools run that read
     *
     * @throws Refused when the assistant may not be used here now
     */
    public function run(string $conversation, string $tool, array $arguments, bool $confirmed = false): BridgeResult
    {
        $scope = Conversation::query()->find($conversation);
        if ($scope === null || app(Panel::class)->getId() !== CustomerPanelProvider::ID) {
            throw new Refused(Refusal::NotFound);
        }
        $why = $this->questions->ask(Auth::user(), $scope);
        $why === null || throw new Refused($why);

        $instance = self::tools()[$tool] ?? null;
        if ($instance === null) {
            return BridgeResult::failed("There is no tool \"{$tool}\".");
        }
        if (! $confirmed && ! $instance->isReadOnly()) {
            return BridgeResult::failed('This changes something, so the person has to confirm it first.');
        }
        try {
            return Saas::only($scope->workspace_id, $scope->things, fn (): BridgeResult => ScopeGuard::during($scope, fn (): BridgeResult => BridgeResult::of(
                app(ActivityLog::class)->withSource('ai', McpBridge::VIA, fn () => $instance->handle(new Request($arguments))),
            )));
        } catch (Throwable $e) {
            // Its class and place, never its message: that can have text of a customer in it.
            Log::error("The tool {$instance->name()} of the assistant for customers was stopped: ".$e::class.' at '.basename($e->getFile()).':'.$e->getLine());

            return BridgeResult::failed(__('That did not work.'));
        }
    }

    /**
     * The tools of the customer panel, without those the app left out.
     *
     * @return array<string, CustomerTool> by name, new ones for each call: a tool keeps what it found
     */
    public static function tools(): array
    {
        $panel = app(Panel::class);
        $plugin = $panel->hasPlugin(CustomerAssistantPlugin::ID) ? $panel->getPlugin(CustomerAssistantPlugin::ID) : null;
        if (! $plugin instanceof CustomerAssistantPlugin) {
            return [];
        }
        $tools = [];
        foreach ($panel->getTools() as $class) {
            $tool = app($class);
            if ($tool instanceof CustomerTool && ! in_array($tool->name(), $plugin->left(), true)) {
                $tools[$tool->name()] = $tool;
            }
        }

        return $tools;
    }
}
