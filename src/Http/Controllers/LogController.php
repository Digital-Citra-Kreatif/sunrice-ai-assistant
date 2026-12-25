<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Sunrice\AiAssistant\Models\AssistantChange;
use Sunrice\AiAssistant\Models\AssistantRequest;
use Sunrice\AiAssistant\Support\PanelTime;

/** Administration → AI assistant log: every chat request, newest first. */
final class LogController
{
    public function index(Request $request): Response
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:ok,error,stopped,refused,blocked,pending'],
            'user' => ['nullable', 'integer'],
            'model' => ['nullable', 'string', 'max:200'],
            'search' => ['nullable', 'string', 'max:200'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $query = AssistantRequest::query()
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($filters['user'] ?? null, fn (Builder $q, int $user) => $q->where('user_id', $user))
            ->when($filters['model'] ?? null, fn (Builder $q, string $model) => $q->where('model', $model))
            ->when($filters['from'] ?? null, fn (Builder $q, string $from) => $q->where('created_at', '>=', PanelTime::stored(PanelTime::day($from))))
            ->when($filters['to'] ?? null, fn (Builder $q, string $to) => $q->where('created_at', '<', PanelTime::stored(PanelTime::day($to)->addDay())))
            ->when($filters['search'] ?? null, function (Builder $q, string $search) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
                $q->where(fn (Builder $w) => $w->where('prompt', 'like', $like)->orWhere('response', 'like', $like)->orWhere('ip_address', 'like', $like)->orWhere('user_name', 'like', $like));
            });
        $page = $query->latest('id')->paginate(50, ['id', 'user_id', 'user_name', 'ip_address', 'conversation_id', 'status', 'provider', 'model', 'requested_model',
            'fallback_index', 'prompt', 'error', 'tokens_in', 'tokens_out', 'latency_ms', 'created_at'])->withQueryString();

        return Inertia::render('AiAssistant/Logs', [
            'filters' => $filters,
            'requests' => [
                'data' => collect($page->items())->map(fn (AssistantRequest $r) => [
                    'id' => $r->id, 'user' => $r->user_name, 'user_id' => $r->user_id, 'ip' => $r->ip_address, 'status' => $r->status,
                    'provider' => $r->provider, 'model' => $r->model, 'requested_model' => $r->requested_model, 'fallback' => $r->fallback_index,
                    'prompt' => mb_substr((string) $r->prompt, 0, 160), 'error' => $r->error !== null ? mb_substr($r->error, 0, 160) : null,
                    'tokens_in' => $r->tokens_in, 'tokens_out' => $r->tokens_out, 'latency_ms' => $r->latency_ms,
                    'created_at' => $r->created_at->toIso8601String(),
                ])->all(),
                'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(),
            ],
            'users' => AssistantRequest::query()->whereNotNull('user_id')->select('user_id', 'user_name')->distinct()->orderBy('user_name')->limit(200)->get()
                ->map(fn ($r) => ['id' => $r->user_id, 'name' => $r->user_name])->unique('id')->values(),
            'models' => AssistantRequest::query()->whereNotNull('model')->distinct()->orderBy('model')->limit(100)->pluck('model'),
            'keepDays' => config('ai-assistant.log.keep_days'),
        ]);
    }

    public function show(AssistantRequest $assistantRequest): JsonResponse
    {
        $r = $assistantRequest;

        return response()->json([
            'id' => $r->id, 'user' => $r->user_name, 'user_id' => $r->user_id, 'ip' => $r->ip_address, 'user_agent' => $r->user_agent,
            'conversation_id' => $r->conversation_id, 'status' => $r->status, 'provider' => $r->provider, 'model' => $r->model,
            'requested_model' => $r->requested_model, 'fallback' => $r->fallback_index, 'prompt' => $r->prompt, 'response' => $r->response,
            'tool_calls' => $r->tool_calls ?? [], 'error' => $r->error, 'tokens_in' => $r->tokens_in, 'tokens_out' => $r->tokens_out,
            'latency_ms' => $r->latency_ms, 'created_at' => $r->created_at->toIso8601String(),
            'changes' => AssistantChange::query()->where('request_id', $r->id)->get()->map(fn (AssistantChange $c) => $c->card())->all(),
        ]);
    }
}
