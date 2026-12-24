<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers\Changes;

use RuntimeException;

/** Ends the transaction of a confirmed change, so that nothing of it is saved, and says why on the card. */
final class NotDone extends RuntimeException
{
    public function __construct(public readonly Status $status, string $why = '')
    {
        parent::__construct($why);
    }
}
