<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Agent;

use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\JsonSchema\Types\ObjectType;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Streaming\Events\ReasoningDelta;
use Laravel\Ai\Streaming\Events\StreamEvent;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\ToolCall;
use Laravel\Ai\Streaming\Events\ToolInputDelta;

/** The tokens of a step that was cut off before its provider said how many it used. */
final class TokenEstimate
{
    /** Bytes for one token, rather too few than too many: the most a step can cost is what counts. */
    private const BYTES_PER_TOKEN = 3;

    public static function of(int $bytes): int
    {
        return (int) ceil($bytes / self::BYTES_PER_TOKEN);
    }

    /** What was sent: the rules, the conversation and the tools. */
    public static function sent(PendingStep $step): int
    {
        $sent = (string) $step->instructions;
        foreach ($step->messages as $message) {
            $sent .= "\n----------".$message->content;
            $sent .= $message instanceof AssistantMessage ? self::json($message->toolCalls) : '';
            $sent .= $message instanceof ToolResultMessage ? self::json($message->toolResults) : '';
        }
        foreach ($step->tools as $tool) {
            $sent .= $tool instanceof Tool ? $tool->description().self::json((new ObjectType($tool->schema(new JsonSchemaTypeFactory)))->toArray()) : '';
        }

        return self::of(strlen($sent));
    }

    /** Bytes that came with an event. */
    public static function bytes(StreamEvent $event): int
    {
        return match (true) {
            $event instanceof TextDelta, $event instanceof ReasoningDelta, $event instanceof ToolInputDelta => strlen($event->delta),
            $event instanceof ToolCall => strlen(self::json($event->toolCall->arguments)),
            default => 0,
        };
    }

    private static function json(mixed $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }
}
