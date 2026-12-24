<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers;

use LogicException;

/** A tool loaded a record that isn't in the conversation. */
final class OutsideScope extends LogicException
{
    public function __construct()
    {
        parent::__construct('A record from outside the conversation was loaded. Use records() and find() of CustomerTool, and never start from the model.');
    }
}
