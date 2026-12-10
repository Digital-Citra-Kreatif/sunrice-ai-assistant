<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Http\Stream;

use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A fixed reply (a refusal, a limit reached) in the same stream format as the assistant's, so the chat shows it like any other. */
final class CannedReply
{
    /** @param  array<string, mixed>  $metadata */
    public static function response(string $text, array $metadata = []): StreamedResponse
    {
        $id = (string) Str::uuid7();
        $parts = [
            ['type' => 'start', 'messageId' => $id, 'messageMetadata' => $metadata],
            ['type' => 'start-step'],
            ['type' => 'text-start', 'id' => $id],
            ['type' => 'text-delta', 'id' => $id, 'delta' => $text],
            ['type' => 'text-end', 'id' => $id],
            ['type' => 'finish-step'],
            ['type' => 'finish', 'finishReason' => 'stop', 'messageMetadata' => $metadata],
        ];

        return response()->stream(function () use ($parts) {
            foreach ($parts as $part) {
                echo 'data: '.json_encode($part, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n\n";
            }
            echo "data: [DONE]\n\n";
        }, 200, ['Content-Type' => 'text/event-stream', 'Cache-Control' => 'no-cache, no-transform', 'X-Accel-Buffering' => 'no', 'x-vercel-ai-ui-message-stream' => 'v1']);
    }
}
