<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers\Chat;

use Closure;
use Generator;
use Illuminate\Http\Client\RequestException;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Illuminate\JsonSchema\Types\ObjectType;
use Illuminate\Support\Facades\Auth;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\InvalidApiKeyException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Gateway\StepResponse;
use Laravel\Ai\Gateway\StepResult;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\PendingStep;
use Laravel\Ai\Responses\Data\FinishReason;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Streaming\Events\Error;
use Laravel\Ai\Streaming\Events\ReasoningDelta;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\ToolCall;
use Laravel\Ai\Streaming\Events\ToolInputDelta;
use Sunrice\AiAssistant\Agent\ModelChain;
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
    /** Bytes for one token, rather too few than too many: the most a step can cost is what counts. */
    private const BYTES_PER_TOKEN = 3;

    /** What ended the answer early, for the page. */
    public private(set) ?NotNow $stopped = null;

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

    /** @param  Closure(PendingStep): StepResult  $next */
    public function handle(PendingStep $step, Closure $next): StepResult
    {
        $this->close('Abandoned'); // Of an attempt that a fallback took over.
        if ($this->card !== null || connection_aborted() === 1) {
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
        $in = self::tokensIn($step);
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
        $text = '';
        try {
            foreach ($result as $event) {
                $this->came += match (true) {
                    $event instanceof TextDelta, $event instanceof ReasoningDelta, $event instanceof ToolInputDelta => strlen($event->delta),
                    $event instanceof ToolCall => strlen(self::json($event->toolCall->arguments)),
                    default => 0,
                };
                $text .= $event instanceof TextDelta ? $event->delta : '';
                if ($event instanceof Error) { // Before it is seen: a fallback leaves here.
                    $this->settle($event->usage->inputTokens ?? $this->open['in'] ?? 0, $event->usage->outputTokens ?? $this->tokensOut(), 'StreamError');
                }

                $this->turn?->stay();
                yield $event;

                if (connection_aborted() === 1) {
                    // Nobody reads on. laravel/ai keeps what came as the answer, and stops.
                    $usage = new TextUsage($this->open['in'] ?? 0, $this->tokensOut());
                    $this->close('Stopped');

                    return new StepResponse($text, [], FinishReason::Cancelled, $usage, new Meta($step->provider, $step->model));
                }
            }
            $response = $result->response();
            // A provider that says nothing of its use isn't free.
            $response === null || $this->settle($response->usage->inputTokens ?: ($this->open['in'] ?? 0), $response->usage->outputTokens ?: $this->tokensOut());

            return $response;
        } catch (Throwable $e) {
            $this->fail($e);

            throw $e;
        } finally {
            $this->close('Broken');
        }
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
        return (int) ceil($this->came / self::BYTES_PER_TOKEN);
    }

    private static function tokensIn(PendingStep $step): int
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

        return (int) ceil(strlen($sent) / self::BYTES_PER_TOKEN);
    }

    private static function json(mixed $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
    }
}
