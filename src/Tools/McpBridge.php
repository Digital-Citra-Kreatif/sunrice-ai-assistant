<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools;

use Generator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Container\Container;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request as McpRequest;
use Laravel\Mcp\Response as McpResponse;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool as McpTool;
use Sunrice\Admin\Activity\ActivityLog;

/**
 * Runs one of Sunrice's own AI tools (Commerce's commerce_*, the CMS's
 * cms_*) as the signed-in admin, so the assistant goes through the same
 * permission checks, validation, actions and activity log as the admin
 * and MCP agents do. Changes are logged with the source "AI agent", via
 * "AI assistant".
 */
final class McpBridge
{
    public const VIA = 'AI assistant';

    /**
     * @param  class-string<McpTool>  $tool
     * @param  array<string, mixed>  $arguments
     */
    public function call(string $tool, array $arguments, bool $asAssistant = true): BridgeResult
    {
        $instance = app($tool);
        $container = Container::getInstance();
        $previous = $container->bound(McpRequest::class) ? $container->make(McpRequest::class) : null;
        $container->instance(McpRequest::class, new McpRequest($arguments));

        try {
            $run = fn () => $container->call([$instance, 'handle']);
            // Undo is the admin's own doing, logged as theirs.
            $response = $asAssistant ? app(ActivityLog::class)->withSource('ai', self::VIA, $run) : $run();

            return $this->result($response);
        } catch (ValidationException $e) {
            return BridgeResult::failed(collect($e->errors())->flatten()->implode(' '));
        } catch (AuthorizationException $e) {
            return BridgeResult::failed($e->getMessage() !== '' ? $e->getMessage() : 'You don\'t have permission for this.');
        } finally {
            $previous !== null ? $container->instance(McpRequest::class, $previous) : $container->forgetInstance(McpRequest::class);
        }
    }

    private function result(mixed $response): BridgeResult
    {
        if ($response instanceof ResponseFactory) {
            $structured = $response->getStructuredContent();
            if (is_array($structured) && $structured !== []) {
                return BridgeResult::ok($structured);
            }
            $response = $response->responses()->all();
        }
        $items = $response instanceof Generator ? iterator_to_array($response, false) : (is_array($response) ? $response : [$response]);
        $final = collect($items)->filter(fn ($item) => $item instanceof McpResponse && ! $item->isNotification())->last();
        if (! $final instanceof McpResponse) {
            return BridgeResult::ok(null);
        }
        $text = (string) $final->content();
        if ($final->isError()) {
            return BridgeResult::failed($text);
        }
        $decoded = json_decode($text, true);

        return BridgeResult::ok(json_last_error() === JSON_ERROR_NONE ? $decoded : $text);
    }
}
