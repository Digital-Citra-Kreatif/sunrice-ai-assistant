<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers\Chat;

use Closure;
use Generator;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Auth;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\InvalidApiKeyException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Exceptions\StreamErrorException;
use Laravel\Ai\Gateway\StepResponse;
use Laravel\Ai\Gateway\StepResult;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Responses\Data\FinishReason;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Streaming\Events\Error;
use Laravel\Ai\Streaming\Events\TextDelta;
use Sunrice\AiAssistant\Agent\ModelChain;
use Sunrice\AiAssistant\Agent\TokenEstimate;
use Sunrice\AiAssistant\Customers\Changes\Card;
use Sunrice\AiAssistant\Customers\Conversation;
use Sunrice\AiAssistant\Customers\CreditLedger;
use Sunrice\AiAssistant\Customers\Credits;
use Sunrice\AiAssistant\Customers\EightQuestions;
use Sunrice\AiAssistant\Customers\OutOfCredits;
use Sunrice\AiAssistant\Customers\Refusal;
use Throwable;

/**
 * Around each step of an answer, as middleware of laravel/ai: the eight
 * questions are asked, the most it can cost is held, and what it used is
 * settled, however it ends. One for a whole answer, its fallbacks included.
 *
 * A provider that says what it used is believed. Without that (the browser
 * went away, the connection broke) what was sent and what came until then
 * counts, estimated.
 */
final class StepMeter
{
    /** What ended the answer early, for the page. */
    public private(set) ?NotNow $stopped = null;

    /** The error that ended the answer after its first words. */
    public private(set) ?Throwable $broke = null;

    /** The browser went away before the answer was done. */
    private bool $gone = false;

    /** The last step used all the tokens a step may. */
    private bool $full = false;

    /** The change that this answer asked for. It ends there: the person decides. */
    public ?Card $card = null;

    /** @var array{hold: int, provider: string, model: string, index: int, in: int}|null the step that runs now */
    private ?array $open = null;

    /** Bytes that came in this step. */
    private int $came = 0;

    private readonly int $started;

    /** @param  list<array{provider: string, model: string}>  $chain */
    public function __construct(private readonly string $conversation, private readonly array $chain, private readonly EightQuestions $questions, private readonly CreditLedger $ledger, private readonly ?Turn $turn = null)
    {
        $this->started = now()->getTimestamp();
    }

    /** Why the answer isn't whole: "stopped", "error" or "length". Null when it is. */
    public function ended(): ?string
    {
        return match (true) {
            $this->gone, $this->stopped !== null => 'stopped',
            $this->broke !== null => 'error',
            $this->full => 'length',
            default => null,
        };
    }

    /** @param  Closure(PendingStep): StepResult  $next */
    public function handle(PendingStep $step, Closure $next): StepResult
    {
        $this->close('Abandoned'); // Of an attempt that a fallback took over.
        if ($this->card !== null || $this->gone()) {
            return StepResult::stop();
        }
        try {
            $this->hold($step);
        } catch (NotNow $e) {
            $this->stopped = $e;

            // What there is of an answer stays. Without any, nothing is kept, not the question either.
            return $step->isFirstStep() ? throw $e : StepResult::stop();
        }
        try {
            $result = $next($step);
        } catch (Throwable $e) {
            $this->fail($e);

            throw $e;
        }

        return new StepResult($this->measured($step, $result), $result->step, $result->context, $result->startedAt);
    }

    /** Before a tool runs: it may take as long as a step. */
    public function stay(): void
    {
        $this->turn?->renew();
    }

    /** Settles what is still open, by what was sent and what came. Safe to call again. */
    public function close(?string $error = null): void
    {
        $this->settle($this->open['in'] ?? 0, $this->tokensOut(), $error);
    }

    /** @throws NotNow */
    private function hold(PendingStep $step): void
    {
        $conversation = Conversation::query()->find($this->conversation); // Again: it can be deleted meanwhile.
        $why = $conversation === null ? Refusal::NotFound : $this->questions->ask(Auth::user(), $conversation);
        $why === null || throw NotNow::refused($why);
        now()->getTimestamp() - $this->started < Turn::MAX_SECONDS || throw new NotNow('long', __('This took too long. Ask for a smaller part of it.'));
        $this->turn?->renew() !== false || throw new NotNow('long', __('This took longer than expected, so the answer ends here. Ask again.'));

        $index = ModelChain::indexOf($step->provider);
        $in = TokenEstimate::sent($step);
        try {
            $hold = $this->ledger->hold($conversation, max(1, Credits::of($step->model, $in, $step->options->maxTokens ?? CustomerAgent::maxTokensPerStep())));
        } catch (OutOfCredits $e) {
            throw NotNow::without($e);
        }
        $this->came = 0;
        $this->open = ['hold' => $hold, 'provider' => $this->chain[$index]['provider'] ?? $step->provider, 'model' => $step->model, 'index' => $index, 'in' => $in];
    }

    /** @return Generator<int, mixed, mixed, StepResponse|null> */
    private function measured(PendingStep $step, StepResult $result): Generator
    {
        [$text, $error] = ['', null];
        try {
            foreach ($result as $event) {
                $this->came += TokenEstimate::bytes($event);
                $text .= $event instanceof TextDelta ? $event->delta : '';
                if ($event instanceof Error) { // Before it is seen: a fallback leaves here.
                    $error = $event;
                    $this->settle($event->usage->inputTokens ?? $this->open['in'] ?? 0, $event->usage->outputTokens ?? $this->tokensOut(), 'StreamError');
                }

                $this->turn?->stay();
                yield $event;

                if ($this->gone()) {
                    $this->close('Stopped');

                    return $this->cut($step, $text, FinishReason::Cancelled);
                }
            }
            $response = $result->response();
            $this->full = $response?->finishReason === FinishReason::Length;
            if ($response === null && $text !== '') {
                $this->broke = new StreamErrorException($error);

                return $this->cut($step, $text, FinishReason::Error);
            }
            // A provider that says nothing of its use isn't free.
            $response === null || $this->settle($response->usage->inputTokens ?: ($this->open['in'] ?? 0), $response->usage->outputTokens ?: $this->tokensOut());

            return $response;
        } catch (Throwable $e) {
            $this->fail($e);
            if ($text === '') {
                throw $e;
            }
            $this->broke = $e;

            return $this->cut($step, $text, FinishReason::Error);
        } finally {
            $this->close('Broken');
        }
    }

    /** What came until then: laravel/ai keeps it as the answer, and stops. */
    private function cut(PendingStep $step, string $text, FinishReason $why): StepResponse
    {
        return new StepResponse($text, [], $why, new TextUsage, new Meta($step->provider, $step->model));
    }

    private function gone(): bool
    {
        return $this->gone = $this->gone || connection_aborted() === 1;
    }

    /** What a provider refused costs nothing. Of any other error nobody knows. */
    private function fail(Throwable $e): void
    {
        $refused = $this->came === 0 && ($e instanceof RateLimitedException || $e instanceof ProviderOverloadedException || $e instanceof InsufficientCreditsException
            || $e instanceof InvalidApiKeyException || $e instanceof RequestException);
        $refused ? $this->settle(0, 0, class_basename($e)) : $this->close(class_basename($e));
    }

    private function settle(int $in, int $out, ?string $error = null): void
    {
        [$step, $this->open] = [$this->open, null];
        $step === null || $this->ledger->settle($step['hold'], $step['provider'], $step['model'], $in, $out, $step['index'], $error);
    }

    private function tokensOut(): int
    {
        return TokenEstimate::of($this->came);
    }
}
