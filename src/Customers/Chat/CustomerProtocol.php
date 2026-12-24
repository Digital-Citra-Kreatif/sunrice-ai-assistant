<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers\Chat;

use Closure;
use Generator;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\StreamableAgentResponse;
use Laravel\Ai\Streaming\Events\Error;
use Laravel\Ai\Streaming\Events\StreamEvent;
use Laravel\Ai\Streaming\Events\StreamStart;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\TextEnd;
use Laravel\Ai\Streaming\Events\TextStart;
use Laravel\Ai\Streaming\Events\ToolCall;
use Laravel\Ai\Streaming\Events\ToolInputStart;
use Sunrice\AiAssistant\Http\Stream\AssistantProtocol;
use Sunrice\AiAssistant\Support\AssistantContext;
use Throwable;

/**
 * An answer on its way to a customer: its text, the card of a change it
 * asked for, and why it ended early.
 * Tools, tokens, thoughts and the words of a provider's error stay here.
 */
final class CustomerProtocol extends AssistantProtocol
{
    /** When something was last written, in seconds. */
    private float $wrote = 0;

    /** @param  Closure(): void  $end  runs once nothing more comes, however it ended */
    public function __construct(private readonly StepMeter $meter, private readonly Closure $end)
    {
        parent::__construct(new AssistantContext);
    }

    protected function parts(StreamableAgentResponse $response): Generator
    {
        ignore_user_abort(true); // StepMeter sees it, and ends the answer in order.
        try {
            yield from parent::parts($response);
        } catch (Throwable $e) {
            if ($this->meter->stopped === null) {
                // Its class and place, never its message: that can have text of a customer in it.
                Log::error('An answer of the assistant for customers broke: '.$e::class.' at '.basename($e->getFile()).':'.$e->getLine());
                $this->errored || yield from $this->maskedErrorParts();
            }
        } finally {
            ($this->end)();
        }
        if ($this->meter->card !== null) {
            yield from $this->yieldPart(['type' => 'data-card', 'id' => $this->meter->card->id, 'data' => $this->meter->card->toCard()]);
        }
        if ($this->meter->stopped !== null) {
            yield from $this->yieldPart(['type' => 'data-stopped', 'data' => $this->meter->stopped->toArray(), 'transient' => true]);
        }
    }

    protected function mapEvent(StreamEvent $event): ?array
    {
        $part = parent::mapEvent($event); // Also what tells the words before a tool from the answer.

        return match (true) {
            $event instanceof StreamStart, $event instanceof TextStart, $event instanceof TextDelta, $event instanceof TextEnd => $part,
            // The answer is being looked up: nothing about what or how.
            $event instanceof ToolInputStart, $event instanceof ToolCall => ['type' => 'data-looking', 'data' => true, 'transient' => true],
            $event instanceof Error => ['type' => 'error', 'errorText' => self::broke()],
            default => null,
        } ?? $this->alive();
    }

    protected function yieldPart(array $part): Generator
    {
        $this->wrote = now()->getPreciseTimestamp(3) / 1000;

        yield from parent::yieldPart($part);
    }

    /**
     * PHP notices that the browser is gone only when it writes. So while the
     * model thinks, or its first words wait, there is a sign of life each second.
     *
     * @return array<string, mixed>|null
     */
    private function alive(): ?array
    {
        return now()->getPreciseTimestamp(3) / 1000 - $this->wrote >= 1 ? ['type' => 'data-alive', 'data' => true, 'transient' => true] : null;
    }

    protected function finishPart(string $reason, TextUsage $usage): array
    {
        return ['type' => 'finish', 'finishReason' => $reason === 'length' ? 'length' : 'stop'];
    }

    /** @return array<string, mixed> */
    protected function metadata(): array
    {
        return [];
    }

    protected function maskedErrorParts(): Generator
    {
        yield from $this->yieldPart(['type' => 'error', 'errorText' => self::broke()]);
    }

    private static function broke(): string
    {
        return __('The assistant could not answer just now. Try again.');
    }
}
