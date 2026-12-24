<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers\Changes;

/**
 * Text of a record or a model on a card. What can't be seen, or turns the
 * direction of what can, is shown by its number instead of left out: it is
 * part of what would be saved.
 */
final class PlainText
{
    private const LINE = 160;

    /** An emoji can be made of several, with a joiner between them. */
    private const JOINER = '(?<=[\p{Extended_Pictographic}\p{Emoji_Modifier}\x{FE0F}])\x{200D}(?=\p{Extended_Pictographic})|(?<=\p{Emoji})\x{FE0F}';

    /**
     * On one line, and the whole text when that isn't all of it.
     *
     * @return array{text: string, full: string|null}
     */
    public static function of(string $text): array
    {
        $full = self::visible($text);
        $line = str_replace("\n", ' ↵ ', $full);

        return mb_strlen($line) <= self::LINE && $line === $full
            ? ['text' => $full, 'full' => null]
            : ['text' => mb_strlen($line) <= self::LINE ? $line : rtrim(mb_substr($line, 0, self::LINE - 1)).'…', 'full' => $full];
    }

    public static function visible(string $text): string
    {
        $text = str_replace(["\r\n", "\r", "\u{2028}", "\u{2029}"], "\n", mb_scrub($text, 'UTF-8'));

        return (string) preg_replace_callback('/(?:'.self::JOINER.')(*SKIP)(*FAIL)|(?!\n)[\p{C}\p{Default_Ignorable_Code_Point}\x{2800}]/u',
            fn (array $found): string => sprintf('[U+%04X]', mb_ord($found[0], 'UTF-8')), $text);
    }
}
