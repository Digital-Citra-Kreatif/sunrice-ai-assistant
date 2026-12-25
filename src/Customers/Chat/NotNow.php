<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers\Chat;

use Illuminate\Http\JsonResponse;
use RuntimeException;
use Sunrice\AiAssistant\Customers\CreditLedger;
use Sunrice\AiAssistant\Customers\OutOfCredits;
use Sunrice\AiAssistant\Customers\Refusal;

/** Why there is no answer, or no more of it, said to the person. What they wrote goes back into the field. */
final class NotNow extends RuntimeException
{
    /** @param  string  $why  what the page does with it: gone, off, private, notice, credits, busy, slow, long */
    public function __construct(public readonly string $why, string $message, public readonly int $status = 409)
    {
        parent::__construct($message);
    }

    public static function refused(Refusal $refusal): self
    {
        return match ($refusal) {
            Refusal::NotFound, Refusal::Role, Refusal::Things => new self('gone', Refusal::Role->message(), 404), // The same for all three.
            Refusal::Impersonated => new self('private', $refusal->message(), 403),
            default => new self('off', $refusal->message()),
        };
    }

    public static function without(OutOfCredits $credits): self
    {
        $date = CreditLedger::renews()->locale(app()->getLocale())->translatedFormat('j F');

        return new self('credits', match (true) {
            $credits->ofTheApp && $credits->always => __('The assistant can\'t answer this for now.'),
            $credits->ofTheApp => __('The assistant has done all it can this month. It is back on :date.', ['date' => $date]),
            $credits->always => __('This answer needs more AI credits than the plan of this workspace has in a month.'),
            default => __('There are not enough AI credits left this month. New ones come on :date.', ['date' => $date]),
        });
    }

    /** It is an answer and no error, so no log has it. */
    public function report(): bool
    {
        return true;
    }

    public function render(): JsonResponse
    {
        return response()->json($this->toArray(), $this->status);
    }

    /** @return array{why: string, message: string} */
    public function toArray(): array
    {
        return ['why' => $this->why, 'message' => $this->getMessage()];
    }
}
