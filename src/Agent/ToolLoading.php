<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Agent;

use Closure;
use Illuminate\Support\Str;
use Laravel\Ai\Gateway\StepResult;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Responses\Data\ToolResult;
use Sunrice\AiAssistant\Tools\FindTools;
use Sunrice\AiAssistant\Tools\ToolCatalog;

/**
 * Per step, what goes to the model: the core tools, the tools find_tools
 * loaded and those already called in this conversation (so a call the
 * admin confirms later still has its tool), never all of them. And tool
 * results from earlier turns shortened: the model has already answered
 * from them.
 */
final class ToolLoading
{
    /** Characters an earlier turn's tool result keeps. */
    public const OLD_RESULT_CHARS = 1200;

    public function __construct(private readonly FindTools $finder) {}

    public function handle(PendingStep $step, Closure $next): StepResult
    {
        return $next($step->onlyTools(...$this->names($step->messages))->withMessages($this->shortened($step->messages)));
    }

    /**
     * @param  array<int, Message>  $messages
     * @return list<string>
     */
    public function names(array $messages): array
    {
        $names = app(ToolCatalog::class)->core();
        foreach ($messages as $message) {
            if (! $message instanceof AssistantMessage) {
                continue;
            }
            foreach ($message->toolCalls as $call) {
                $names[] = $call->name;
                if ($call->name === FindTools::NAME) {
                    array_push($names, ...$this->finder->found($call->arguments));
                }
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * @param  array<int, Message>  $messages
     * @return array<int, Message>
     */
    public function shortened(array $messages): array
    {
        $newest = null;
        foreach ($messages as $index => $message) {
            if ($message instanceof UserMessage) {
                $newest = $index;
            }
        }
        foreach ($messages as $index => $message) {
            if ($newest === null || $index >= $newest || ! $message instanceof ToolResultMessage) {
                continue;
            }
            $messages[$index] = new ToolResultMessage($message->toolResults->map(fn (ToolResult $result): ToolResult => new ToolResult(
                $result->id, $result->name, $result->arguments, self::short($result->result), $result->resultId, $result->denied, $result->failed,
            ))->values());
        }

        return $messages;
    }

    private static function short(mixed $result): mixed
    {
        if (! is_string($result) || mb_strlen($result) <= self::OLD_RESULT_CHARS || str_contains($result, '"needs_confirmation"')) {
            return $result;
        }

        return Str::limit($result, self::OLD_RESULT_CHARS, '… (shortened; call the tool again for the full result)');
    }
}
