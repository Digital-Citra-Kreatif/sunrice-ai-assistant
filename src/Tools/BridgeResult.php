<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools;

/** What a Sunrice tool answered: its data, or the error it gave. */
final class BridgeResult
{
    private function __construct(public readonly bool $ok, public readonly mixed $data, public readonly ?string $error) {}

    public static function ok(mixed $data): self
    {
        return new self(true, $data, null);
    }

    public static function failed(string $error): self
    {
        return new self(false, null, $error);
    }
}
