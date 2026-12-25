<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers;

use RuntimeException;

/** The next step doesn't fit in what is left this month. */
final class OutOfCredits extends RuntimeException
{
    /**
     * @param  bool  $ofTheApp  whether the limit for all customers together is reached, and not the owner's own
     * @param  bool  $always  whether a whole month has too few for it, so that a new month doesn't help
     */
    public function __construct(public readonly bool $ofTheApp, public readonly bool $always)
    {
        parent::__construct($ofTheApp ? 'The credits of all customers together are used up.' : 'The credits of this customer are used up.');
    }
}
