<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Http\Stream;

use Generator;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\StreamableAgentResponse;
use Laravel\Ai\Streaming\Events\StreamEvent;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\TextEnd;
use Laravel\Ai\Streaming\Protocols\VercelDataProtocol;
use Sunrice\AiAssistant\Guard\Redactor;
use Sunrice\AiAssistant\Support\AssistantContext;

/**
 * The Vercel AI SDK UI message stream (what useChat reads), with the
 * reply's text checked for secrets before it leaves (held back to the
 * last space, so a key split across chunks is still caught), and the
 * conversation and log ids in the message metadata.
 */
class AssistantProtocol extends VercelDataProtocol
{
    protected ?StreamableAgentResponse $response = null;

    /** @var array<string, string> text not sent yet, by text part id */
    protected array $held = [];

    public function __construct(protected AssistantContext $context, protected string $language = 'en')
    {
        parent::__construct(null);
    }

    protected function parts(StreamableAgentResponse $response): Generator
    {
        $this->response = $response;

        yield from parent::parts($response);
    }

    protected function mapEvent(StreamEvent $event): ?array
    {
        if ($event instanceof TextDelta) {
            $buffer = ($this->held[$event->messageId] ?? '').$event->delta;
            $cut = self::safeCut($buffer);
            $this->held[$event->messageId] = substr($buffer, $cut);
            $out = Redactor::text(substr($buffer, 0, $cut));

            return $out === '' ? null : ['type' => 'text-delta', 'id' => $event->messageId, 'delta' => $out];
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

    protected function yieldPart(array $part): Generator
    {
        foreach ($this->pending as $pending) {
            yield from parent::yieldPart($pending);
        }
        $this->pending = [];
        if ($part['type'] === 'start') {
            $part['messageMetadata'] = $this->metadata();
        }

        yield from parent::yieldPart($part);
    }

    protected function finishPart(string $reason, TextUsage $usage): array
    {
        $part = parent::finishPart($reason, $usage);
        $part['messageMetadata'] = [...($part['messageMetadata'] ?? []), ...$this->metadata()];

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
