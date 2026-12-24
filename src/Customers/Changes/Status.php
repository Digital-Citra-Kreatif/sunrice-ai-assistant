<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers\Changes;

/** What became of a card. The last two are never saved: they follow from the time. */
enum Status: string
{
    case Waiting = 'waiting';
    /** Somebody pressed Confirm. It never runs again from here. */
    case Running = 'running';
    /** Saved together with the change, or not at all. */
    case Done = 'done';
    case Cancelled = 'cancelled';
    /** The record isn't as the card showed it any more. Nothing ran. */
    case Changed = 'changed';
    /** Not allowed any more, or the tool said no. Nothing was saved. */
    case Refused = 'refused';
    case Expired = 'expired';
    /** Its process ended halfway, or was never heard of again. */
    case Unknown = 'unknown';

    /** For the model, with the next message. */
    public function toModel(): string
    {
        return match ($this) {
            self::Waiting => 'waits for the customer, nothing was changed',
            self::Running => 'being done now',
            self::Done => 'done',
            self::Cancelled => 'cancelled by the customer, nothing was changed',
            self::Changed => 'not done, because the record was changed in the meantime',
            self::Refused => 'refused by the app, nothing was changed',
            self::Expired => 'expired without an answer, nothing was changed',
            self::Unknown => 'unknown: look up whether it was done',
        };
    }
}
