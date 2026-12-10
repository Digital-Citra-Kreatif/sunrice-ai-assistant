<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Sunrice\AiAssistant\Changes\Undo;
use Sunrice\AiAssistant\Changes\UndoFailed;
use Sunrice\AiAssistant\Models\AssistantChange;

/** POST …/changes/{change}/undo: puts back what the assistant changed. */
final class ChangeController
{
    public function undo(Request $request, int $change, Undo $undo): JsonResponse
    {
        $model = AssistantChange::query()->findOrFail($change);
        try {
            $undo->handle($model, $request->user());
        } catch (UndoFailed $e) {
            return response()->json(['message' => $e->getMessage(), 'change' => $model->fresh()?->card()], 422);
        }

        return response()->json(['message' => 'Undone.', 'change' => $model->fresh()?->card()]);
    }
}
