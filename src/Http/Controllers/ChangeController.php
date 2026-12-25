<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Sunrice\AiAssistant\Changes\Undo;
use Sunrice\AiAssistant\Changes\UndoFailed;
use Sunrice\AiAssistant\Models\AssistantChange;

/** POST …/changes/{change}/undo: puts back what the assistant changed. Someone else's change isn't there, except for those who may see the log. */
final class ChangeController
{
    public function undo(Request $request, int $change, Undo $undo): JsonResponse
    {
        $user = $request->user();
        $model = AssistantChange::query()->find($change);
        abort_unless($model?->visibleTo($user) === true, 404);
        try {
            $undo->handle($model, $user);
        } catch (UndoFailed $e) {
            return response()->json(['message' => $e->getMessage(), 'change' => $undo->card($model->refresh(), $user)], 422);
        }

        return response()->json(['message' => __('Undone.'), 'change' => $undo->card($model->refresh(), $user)]);
    }
}
