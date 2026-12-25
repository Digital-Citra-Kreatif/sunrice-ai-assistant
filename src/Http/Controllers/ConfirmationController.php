<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Sunrice\AiAssistant\Tools\ConfirmationGate;

/**
 * The admin's Confirm or Cancel on a card the assistant showed before a
 * tool that asks first (confirm: true). Only these buttons approve a call.
 */
final class ConfirmationController
{
    public function approve(Request $request, ConfirmationGate $gate, string $confirmation): JsonResponse
    {
        return $this->answer($request, $gate, $confirmation, true);
    }

    public function cancel(Request $request, ConfirmationGate $gate, string $confirmation): JsonResponse
    {
        return $this->answer($request, $gate, $confirmation, false);
    }

    /** What the card asks about, whole: the admin reads it before they confirm. */
    public function code(Request $request, ConfirmationGate $gate, string $confirmation): JsonResponse
    {
        return response()->json(['code' => $gate->code($request->user(), $confirmation) ?? abort(404, __('This request has expired. Ask the assistant again.'))]);
    }

    private function answer(Request $request, ConfirmationGate $gate, string $id, bool $approve): JsonResponse
    {
        $card = $gate->answer($request->user(), $id, $approve) ?? abort(404, __('This request has expired. Ask the assistant again.'));

        return response()->json(['confirmation' => $card]);
    }
}
