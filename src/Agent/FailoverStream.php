<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Agent;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Str;
use Laravel\Ai\Exceptions\FailoverableException;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\StreamableAgentResponse;
use Laravel\Ai\Responses\StreamedAgentResponse;
use Laravel\Ai\Streaming\Events\Error;
use Laravel\Ai\Streaming\Events\TextDelta;
use Sunrice\AiAssistant\Support\AssistantContext;
use Throwable;

/**
 * Streams a reply from the tier's first model, moving to the next one
 * when the provider rate limits, is down or out of credit, or sends an
 * error, as long as the reply hasn't started: no word of it streamed and
 * no changing tool called (read tools that ran are run again). laravel/ai
 * alone only fails over before anything at all has streamed.
 *
 * A failed attempt leaves nothing in the conversation: what laravel/ai
 * kept of it is removed before the next model answers.
 */
final class FailoverStream
{
    /**
     * @param  array<string, string>  $providers  alias => model, in order
     * @param  Closure(array<string, string>, ?string): StreamableAgentResponse  $attempt  streams with one provider, in the conversation (null: a new one)
     * @param  Closure(string, string, string): void  $failedOver  alias, model, why
     */
    public static function make(array $providers, ?string $conversationId, AssistantContext $context, Closure $attempt, Closure $failedOver): StreamableAgentResponse
    {
        $outer = null;
        $outer = new StreamableAgentResponse((string) Str::uuid7(), function () use ($providers, $conversationId, $context, $attempt, $failedOver, &$outer) {
            $aliases = array_keys($providers);
            $last = count($aliases) - 1;
            foreach ($aliases as $index => $alias) {
                $kept = self::messageIds($conversationId);
                $inner = $attempt([$alias => $providers[$alias]], $conversationId);
                $inner->then(fn (StreamedAgentResponse $response) => $outer?->adoptStateFrom($response));
                if ($inner->conversationId !== null) {
                    $outer?->withinConversation($inner->conversationId, $inner->conversationUser);
                }
                $started = false;
                try {
                    foreach ($inner as $event) {
                        if (! $started && $index < $last && $event instanceof Error) {
                            $failedOver($alias, $providers[$alias], 'provider error: '.Str::limit($event->message, 200));
                            self::forget($conversationId, $inner->conversationId, $kept);

                            continue 2;
                        }
                        $started = $started || $event instanceof TextDelta || self::changed($context);
                        yield $event;
                    }

                    return;
                } catch (Throwable $e) {
                    if ($started || self::changed($context) || $index === $last || ! self::failsOver($e)) {
                        throw $e;
                    }
                    $failedOver($alias, $providers[$alias], class_basename($e));
                    self::forget($conversationId, $inner->conversationId, $kept);
                }
            }
        }, new Meta);

        return $outer;
    }

    /** A changing tool ran (or was refused) in this reply: running the reply again could do it twice. */
    private static function changed(AssistantContext $context): bool
    {
        return collect($context->toolCalls)->contains(fn (array $call): bool => $call['write']);
    }

    private static function failsOver(Throwable $e): bool
    {
        return $e instanceof FailoverableException || $e instanceof ConnectionException
            || ($e instanceof RequestException && ($e->response->status() === 429 || $e->response->serverError()));
    }

    /** @return list<string> the conversation's message ids now */
    private static function messageIds(?string $conversationId): array
    {
        return $conversationId === null ? [] : ConversationMessage::query()->where('conversation_id', $conversationId)->pluck('id')->map(fn ($id) => (string) $id)->all();
    }

    /**
     * Removes what a failed attempt stored: its messages, and the conversation it started.
     *
     * @param  list<string>  $kept
     */
    private static function forget(?string $conversationId, ?string $attemptConversation, array $kept): void
    {
        try {
            $id = $conversationId ?? $attemptConversation;
            if ($id === null) {
                return;
            }
            ConversationMessage::query()->where('conversation_id', $id)->whereNotIn('id', $kept)->delete();
            if ($conversationId === null && ! ConversationMessage::query()->where('conversation_id', $id)->exists()) {
                Conversation::query()->whereKey($id)->delete();
            }
        } catch (Throwable $e) {
            report($e);
        }
    }
}
