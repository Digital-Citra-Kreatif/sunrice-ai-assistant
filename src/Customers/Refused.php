<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers;

use RuntimeException;

/** The assistant may not be used here now, so the answer ends. */
final class Refused extends RuntimeException
{
    public function __construct(public readonly Refusal $why)
    {
        parent::__construct("Refused: {$why->name}.");
    }
}
