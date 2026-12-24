<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers\Chat;

/**
 * Whose messages they are, for laravel/ai. Of a kind of its own: the chats of
 * someone who is staff too are of their user model, so the two never mix.
 */
final readonly class Customer
{
    public function __construct(public int $id) {}
}
