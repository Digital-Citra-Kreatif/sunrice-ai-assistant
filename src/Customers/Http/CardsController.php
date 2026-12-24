<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers\Http;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Sunrice\AiAssistant\Customers\Changes\Card;
use Sunrice\AiAssistant\Customers\Changes\Cards;
use Sunrice\AiAssistant\Customers\Chat\Chats;
use Sunrice\AiAssistant\Customers\Chat\NotNow;
use Sunrice\AiAssistant\Customers\Refusal;

/** The two buttons of a card. The browser says which card and nothing else: what it sends along isn't looked at. */
final readonly class CardsController
{
    public function __construct(private Cards $cards, private Chats $chats) {}

    /** What became of it, for a page that lost the connection. It presses nothing. */
    public function show(Request $request, string $card): JsonResponse
    {
        return $this->answer($request, $this->mine($request, $card));
    }

    public function confirm(Request $request, string $card): JsonResponse
    {
        return $this->answer($request, $this->cards->confirm($request->user(), $this->mine($request, $card)));
    }

    public function cancel(Request $request, string $card): JsonResponse
    {
        return $this->answer($request, $this->cards->cancel($this->mine($request, $card)));
    }

    private function mine(Request $request, string $id): Card
    {
        return $this->cards->find($request->user(), $id) ?? abort(404);
    }

    private function answer(Request $request, Card $card): JsonResponse
    {
        $this->chats->find($request->user(), $card->conversation_id) ?? throw NotNow::refused(Refusal::NotFound);

        return response()->json(['card' => $card->toCard()]);
    }
}
