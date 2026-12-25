<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Agent;

use Closure;
use Generator;
use Laravel\Ai\Exceptions\StreamErrorException;
use Laravel\Ai\Gateway\StepResponse;
use Laravel\Ai\Gateway\StepResult;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Responses\Data\FinishReason;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Streaming\Events\Error;
use Laravel\Ai\Streaming\Events\TextDelta;
use Sunrice\AiAssistant\Models\AssistantRequest;
use Throwable;

/**
 * Around each step of an answer, as middleware of laravel/ai: its tokens
 * are logged as soon as it ends, however it ends. Once the browser is gone
 * the step ends, no tool runs and no next step starts. The words that came
 * before that, or before an error, are kept as the answer.
 */
final class AnswerSteps
{
    /** The browser went away before the answer was done. */
    public private(set) bool $stopped = false;

    /** The error that ended the answer after its first words. */
    public private(set) ?Throwable $broke = null;

    /** The last step used all the tokens a step may. */
    private bool $full = false;

    public function __construct(private readonly AssistantRequest $log) {}

    /** Why the answer isn't whole: "stopped", "error" or "length". Null when it is. */
    public function ended(): ?string
    {
        return match (true) {
            $this->stopped => 'stopped',
            $this->broke !== null => 'error',
            $this->full => 'length',
            default => null,
        };
    }

    /** @param  Closure(PendingStep): StepResult  $next */
    public function handle(PendingStep $step, Closure $next): StepResult
    {
        if ($this->gone()) {
            return StepResult::stop();
        }
        $result = $next($step);

        return new StepResult($this->counted($step, $result), $result->step, $result->context, $result->startedAt);
    }

    /** @return Generator<int, mixed, mixed, StepResponse|null> */
    private function counted(PendingStep $step, StepResult $result): Generator
    {
        [$text, $came, $usage, $error] = ['', 0, null, null];
        try {
            foreach ($result as $event) {
                $came += TokenEstimate::bytes($event);
                $text .= $event instanceof TextDelta ? $event->delta : '';
                if ($event instanceof Error) {
                    [$usage, $error] = [$event->usage, $event];
                }
                yield $event;
                if ($this->gone()) {
                    return $this->cut($step, $text, FinishReason::Cancelled);
                }
            }
            $response = $result->response();
            $usage = $response->usage ?? $usage;
            $this->full = $response?->finishReason === FinishReason::Length;
            if ($response === null && $text !== '') {
                $this->broke = new StreamErrorException($error);

                return $this->cut($step, $text, FinishReason::Error);
            }

            return $response;
        } catch (Throwable $e) {
            if ($text === '') {
                throw $e;
            }
            report($this->broke = $e);

            return $this->cut($step, $text, FinishReason::Error);
        } finally {
            // A provider that refused, or broke before its first word, costs nothing.
            $usage ??= $came === 0 && ! $this->stopped ? new TextUsage : new TextUsage(TokenEstimate::sent($step), TokenEstimate::of($came));
            $this->log->tokens_in += $usage->inputTokens;
            $this->log->tokens_out += $usage->outputTokens;
            $this->log->save();
        }
    }

    /** The step as far as it came, without the tools it asked for. */
    private function cut(PendingStep $step, string $text, FinishReason $why): StepResponse
    {
        return new StepResponse($text, [], $why, new TextUsage, new Meta($step->provider, $step->model));
    }

    private function gone(): bool
    {
        return $this->stopped = $this->stopped || connection_aborted() === 1;
    }
}
