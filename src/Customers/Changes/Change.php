<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers\Changes;

use Illuminate\Database\Eloquent\Model;

/**
 * What a tool would change, as the card shows it.
 *
 * @api
 */
final class Change
{
    /** @var list<array{label: string, old: string|null, new: string|null}> */
    public private(set) array $values = [];

    private function __construct(public readonly string $question, public readonly ?Model $record) {}

    /** @param  string  $question  what they are asked, in their language: "Rename this site?" */
    public static function of(string $question, Model $record): self
    {
        return new self($question, $record);
    }

    /** Something that isn't there yet: "Add this site?" */
    public static function new(string $question): self
    {
        return new self($question, null);
    }

    /** One value, each on its own. Give every value that the tool saves, whole: the card clips what is too long and can show all of it. */
    public function value(string $label, string|int|float|bool|null $old, string|int|float|bool|null $new): self
    {
        $this->values[] = ['label' => $label, 'old' => self::text($old), 'new' => self::text($new)];

        return $this;
    }

    /** One value of something new. */
    public function with(string $label, string|int|float|bool|null $new): self
    {
        return $this->value($label, null, $new);
    }

    /** Whether everything is like that already. */
    public function isNothing(): bool
    {
        return $this->record !== null && $this->values !== [] && array_all($this->values, fn (array $value): bool => $value['old'] === $value['new']);
    }

    private static function text(string|int|float|bool|null $value): ?string
    {
        return match (true) {
            $value === null, $value === '' => null,
            is_bool($value) => $value ? __('Yes') : __('No'),
            default => (string) $value,
        };
    }
}
