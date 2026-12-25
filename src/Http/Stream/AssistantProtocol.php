<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Http\Stream;

use Generator;
use Illuminate\Support\Str;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\StreamableAgentResponse;
use Laravel\Ai\Streaming\Events\StreamEvent;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\TextEnd;
use Laravel\Ai\Streaming\Events\ToolCall;
use Laravel\Ai\Streaming\Events\ToolInputStart;
use Laravel\Ai\Streaming\Events\ToolResult;
use Laravel\Ai\Streaming\Protocols\VercelDataProtocol;
use Sunrice\AiAssistant\Agent\AnswerSteps;
use Sunrice\AiAssistant\Guard\Redactor;
use Sunrice\AiAssistant\Support\AssistantContext;

/**
 * The Vercel AI SDK UI message stream (what useChat reads), with the
 * reply's text checked for secrets before it leaves (held back to the
 * last space, so a key split across chunks is still caught), and the
 * conversation and log ids in the message metadata.
 *
 * A step's text is held back at first: text followed by a tool call is
 * the model narrating its steps ("First I'll look up…") and is dropped;
 * past HOLD_CHARS it is the answer and streams. After a Confirm card the
 * card asks: the text is cut to one short line, none if it asks again.
 */
class AssistantProtocol extends VercelDataProtocol
{
    protected ?StreamableAgentResponse $response = null;

    /** @var array<string, string> text not sent yet, by text part id */
    protected array $held = [];

    /** When something was last written, in seconds. */
    private float $wrote = 0;

    public function __construct(protected AssistantContext $context, protected string $language = 'en', private readonly ?AnswerSteps $steps = null)
    {
        parent::__construct(null);
    }

    protected function parts(StreamableAgentResponse $response): Generator
    {
        $this->response = $response;
        ignore_user_abort(true); // The steps see it, and end the answer in order.
        if ($this->steps !== null) {
            // Before the model says anything: a page that stops now knows its chat.
            yield ['type' => 'start', 'messageMetadata' => $this->metadata()];
        }

        foreach (parent::parts($response) as $part) {
            // What a step that broke off held back. And a reply that would end with no text at all (every line led to a tool call, e.g. out of steps): its last line after all.
            if (in_array($part['type'] ?? null, ['finish', 'error'], true)) {
                yield from $this->heldBack();
                yield from $this->lastLine();
            }
            yield $part;
        }
        if ($this->steps?->broke !== null && ! $this->errored) {
            $this->exception = $this->steps->broke;
            yield from $this->maskedErrorParts();
        }
    }

    private function heldBack(): Generator
    {
        foreach ($this->confirmShown ? [] : $this->narration as $id => $text) {
            $this->held[$id] = ($this->held[$id] ?? '').$text;
        }
        $held = array_filter($this->held);
        [$this->narration, $this->held] = [[], []];
        foreach ($held as $id => $text) {
            yield from $this->yieldPart(['type' => 'text-delta', 'id' => $id, 'delta' => Redactor::text($text)]);
        }
    }

    /** @return list<array<string, string>> the last dropped line, when no reply text went out (and no Confirm card asks) */
    protected function lastLine(): array
    {
        if ($this->textSent || $this->confirmShown || trim($this->lastDropped) === '') {
            return [];
        }
        $id = 'aia-last-line';

        return [['type' => 'text-start', 'id' => $id], ['type' => 'text-delta', 'id' => $id, 'delta' => Redactor::text(trim($this->lastDropped))], ['type' => 'text-end', 'id' => $id]];
    }

    /** Whether any reply text went out. */
    protected bool $textSent = false;

    /** The last text dropped as narration: sent when the reply would otherwise have none. */
    protected string $lastDropped = '';

    /** Characters of a step's text held back until it's clear it isn't narration before a tool call. */
    public const HOLD_CHARS = 280;

    /** @var array<string, string> a step's text held back, by text part id */
    protected array $narration = [];

    /** @var array<string, true> text parts past the hold, streaming */
    protected array $live = [];

    /** Whether this reply showed a Confirm card. */
    protected bool $confirmShown = false;

    protected function mapEvent(StreamEvent $event): ?array
    {
        return $this->partOf($event) ?? $this->alive();
    }

    /**
     * PHP notices that the browser is gone only when it writes. So while the
     * model thinks, or its first words wait, there is a sign of life each second.
     *
     * @return array<string, mixed>|null
     */
    protected function alive(): ?array
    {
        return now()->getPreciseTimestamp(3) / 1000 - $this->wrote >= 1 ? ['type' => 'data-alive', 'data' => true, 'transient' => true] : null;
    }

    /** @return array<string, mixed>|null */
    private function partOf(StreamEvent $event): ?array
    {
        if ($event instanceof ToolInputStart || $event instanceof ToolCall) {
            // The text so far in this step leads to a tool call: narration.
            foreach ($this->narration as $dropped) {
                $this->lastDropped = trim($dropped) !== '' ? $dropped : $this->lastDropped;
            }
            $this->narration = [];
        }
        if ($event instanceof ToolResult && is_string($event->toolResult->result) && str_contains($event->toolResult->result, '"needs_confirmation":true')) {
            $this->confirmShown = true;
        }
        if ($event instanceof TextDelta && ! isset($this->live[$event->messageId])) {
            $held = ($this->narration[$event->messageId] ?? '').$event->delta;
            if ($this->confirmShown || mb_strlen($held) <= self::HOLD_CHARS) {
                $this->narration[$event->messageId] = $held;

                return null;
            }
            unset($this->narration[$event->messageId]);
            $this->live[$event->messageId] = true;

            return $this->textDelta($event->messageId, $held);
        }
        if ($event instanceof TextDelta) {
            return $this->textDelta($event->messageId, $event->delta);
        }
        if ($event instanceof TextEnd && isset($this->narration[$event->messageId])) {
            $text = $this->narration[$event->messageId];
            unset($this->narration[$event->messageId]);
            $text = $this->confirmShown ? self::afterConfirmCard($text) : $text;
            if ($text !== '' && ($part = $this->textDelta($event->messageId, $text)) !== null) {
                $this->pending[] = $part;
            }
        }
        if ($event instanceof TextEnd && ($this->held[$event->messageId] ?? '') !== '') {
            // The rest of the text goes out before its end; mapEvent returns one part, so send the rest as part of the end.
            $rest = Redactor::text($this->held[$event->messageId]);
            unset($this->held[$event->messageId]);
            $this->pending[] = ['type' => 'text-delta', 'id' => $event->messageId, 'delta' => $rest];
        }

        return parent::mapEvent($event);
    }

    /** @var list<array<string, mixed>> parts to send before the next one */
    protected array $pending = [];

    /**
     * Text going out, checked for secrets: held back to the last space.
     *
     * @return array<string, mixed>|null
     */
    protected function textDelta(string $id, string $delta): ?array
    {
        $buffer = ($this->held[$id] ?? '').$delta;
        $cut = self::safeCut($buffer);
        $this->held[$id] = substr($buffer, $cut);
        $out = Redactor::text(substr($buffer, 0, $cut));

        return $out === '' ? null : ['type' => 'text-delta', 'id' => $id, 'delta' => $out];
    }

    /**
     * The reply after a Confirm card: the card already asks, so nothing
     * that asks again, and at most one short line.
     */
    public static function afterConfirmCard(string $text): string
    {
        $line = trim((string) strtok(trim($text), "\n"));
        if ($line === '' || str_contains($line, '?')) {
            return '';
        }
        if (mb_strlen($line) > 140 && preg_match('/^.{20,140}?[.!](\s|$)/u', $line, $m) === 1) {
            $line = trim($m[0]);
        }

        return Str::limit($line, 140);
    }

    protected function yieldPart(array $part): Generator
    {
        $this->wrote = now()->getPreciseTimestamp(3) / 1000;
        foreach ($this->pending as $pending) {
            $this->textSent = $this->textSent || $pending['type'] === 'text-delta';
            yield from parent::yieldPart($pending);
        }
        $this->pending = [];
        $this->textSent = $this->textSent || $part['type'] === 'text-delta';
        if ($part['type'] === 'start') {
            $part['messageMetadata'] = $this->metadata();
        }

        yield from parent::yieldPart($part);
    }

    protected function finishPart(string $reason, TextUsage $usage): array
    {
        $part = parent::finishPart($reason, $usage);
        $part['messageMetadata'] = [...($part['messageMetadata'] ?? []), ...$this->metadata(), 'ended' => $this->steps?->ended()];

        return $part;
    }

    /** @return array<string, mixed> */
    protected function metadata(): array
    {
        return ['conversationId' => $this->response->conversationId ?? $this->context->conversationId, 'requestId' => $this->context->requestId];
    }

    /** Where the text can be cut: after the last whitespace, but not right after a label like "password:". */
    public static function safeCut(string $buffer): int
    {
        if (strlen($buffer) > 2000) {
            return strlen($buffer);
        }
        if (preg_match('/^.*\s/s', $buffer, $m) !== 1) {
            return 0;
        }
        $cut = strlen($m[0]);
        if (preg_match('/\b(password|passwd|secret|token|key|kata ?sandi|sandi|bearer)\s*["\']?\s*[:=]?\s*$/i', substr($buffer, 0, $cut), $label, PREG_OFFSET_CAPTURE) === 1) {
            return (int) $label[0][1];
        }

        return $cut;
    }

    protected function maskedErrorParts(): Generator
    {
        $id = $this->language === 'id';
        $text = match (true) {
            $this->exception instanceof RateLimitedException => $id ? 'Penyedia AI sedang membatasi permintaan. Coba lagi sebentar lagi.' : 'The AI provider is rate limiting requests. Try again in a moment.',
            $this->exception instanceof InsufficientCreditsException => $id ? 'Saldo penyedia AI habis. Hubungi pemilik toko.' : 'The AI provider account is out of credit. Ask the store owner.',
            $this->exception instanceof ProviderOverloadedException => $id ? 'Penyedia AI sedang sibuk. Coba lagi atau pilih model lain.' : 'The AI provider is overloaded. Try again or pick another model.',
            default => $id ? 'Asisten tidak dapat menjawab sekarang. Coba lagi atau pilih model lain.' : 'The assistant couldn\'t answer just now. Try again or pick another model.',
        };

        yield from $this->yieldPart(['type' => 'error', 'errorText' => $text]);
    }
}
