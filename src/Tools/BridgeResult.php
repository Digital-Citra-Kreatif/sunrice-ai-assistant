<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools;

use Generator;
use Laravel\Mcp\Response as McpResponse;
use Laravel\Mcp\ResponseFactory;

/** What a Sunrice tool answered: its data, or the error it gave. */
final class BridgeResult
{
    private function __construct(public readonly bool $ok, public readonly mixed $data, public readonly ?string $error) {}

    public static function ok(mixed $data): self
    {
        return new self(true, $data, null);
    }

    public static function failed(string $error): self
    {
        return new self(false, null, $error);
    }

    /** From what the tool's handle() gave back. */
    public static function of(mixed $response): self
    {
        if ($response instanceof ResponseFactory) {
            $structured = $response->getStructuredContent();
            if (is_array($structured) && $structured !== []) {
                return self::ok($structured);
            }
            $response = $response->responses()->all();
        }
        $items = $response instanceof Generator ? iterator_to_array($response, false) : (is_array($response) ? $response : [$response]);
        $final = collect($items)->filter(fn ($item) => $item instanceof McpResponse && ! $item->isNotification())->last();
        if (! $final instanceof McpResponse) {
            return self::ok(null);
        }
        $text = (string) $final->content();
        if ($final->isError()) {
            return self::failed($text);
        }
        $decoded = json_decode($text, true);

        return self::ok(json_last_error() === JSON_ERROR_NONE ? $decoded : $text);
    }
}
