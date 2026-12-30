<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Sunrice\Admin\Preferences\Preferences;
use Sunrice\AiAssistant\Models\AssistantChange;
use Sunrice\AiAssistant\Models\AssistantRequest;
use Sunrice\AiAssistant\Support\PanelTime;

/** AI assistant → Log: every chat request, newest first, and a page for each. */
final class LogController
{
    /** The user's page size (useTablePreferences). */
    public const PREFERENCES = 'table.ai-assistant.logs';

    private const PER_PAGE = 50;

    private const PER_PAGE_OPTIONS = [25, 50, 100, 200];

    public function index(Request $request, Preferences $preferences): Response
    {
        $filters = $request->validate([
            'status' => ['nullable', 'in:ok,error,stopped,refused,blocked,pending'],
            'user' => ['nullable', 'integer'],
            'model' => ['nullable', 'string', 'max:200'],
            'search' => ['nullable', 'string', 'max:200'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'per_page' => ['nullable', 'integer', Rule::in(self::PER_PAGE_OPTIONS)],
        ]);
        $saved = $preferences->table($request->user(), self::PREFERENCES);
        $perPage = (int) ($filters['per_page'] ?? (in_array($saved['perPage'], self::PER_PAGE_OPTIONS, true) ? $saved['perPage'] : self::PER_PAGE));
        unset($filters['per_page']);
        $query = AssistantRequest::query()
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($filters['user'] ?? null, fn (Builder $q, int|string $user) => $q->where('user_id', $user))
            ->when($filters['model'] ?? null, fn (Builder $q, string $model) => $q->where('model', $model))
            ->when($filters['from'] ?? null, fn (Builder $q, string $from) => $q->where('created_at', '>=', PanelTime::stored(PanelTime::day($from))))
            ->when($filters['to'] ?? null, fn (Builder $q, string $to) => $q->where('created_at', '<', PanelTime::stored(PanelTime::day($to)->addDay())))
            ->when($filters['search'] ?? null, function (Builder $q, string $search) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
                $q->where(fn (Builder $w) => $w->where('prompt', 'like', $like)->orWhere('response', 'like', $like)->orWhere('ip_address', 'like', $like)->orWhere('user_name', 'like', $like));
            });
        $page = $query->latest('id')->paginate($perPage, ['id', 'user_name', 'status', 'prompt', 'error', 'tokens_in', 'tokens_out', 'latency_ms', 'created_at'])->withQueryString();

        return Inertia::render('AiAssistant/Logs', [
            'filters' => (object) $filters,
            'requests' => [
                'data' => collect($page->items())->map(fn (AssistantRequest $r) => [...self::row($r), 'prompt' => mb_substr((string) $r->prompt, 0, 160)])->all(),
                'from' => $page->firstItem(), 'to' => $page->lastItem(), 'total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage(),
                'prevUrl' => $page->previousPageUrl(), 'nextUrl' => $page->nextPageUrl(), 'perPage' => $perPage,
            ],
            'perPageOptions' => self::PER_PAGE_OPTIONS,
            'preferences' => ['key' => self::PREFERENCES, ...$saved],
            'users' => AssistantRequest::query()->whereNotNull('user_id')->select('user_id', 'user_name')->distinct()->orderBy('user_name')->limit(200)->get()
                ->map(fn ($r) => ['id' => $r->user_id, 'name' => $r->user_name])->unique('id')->values(),
            'models' => AssistantRequest::query()->whereNotNull('model')->distinct()->orderBy('model')->limit(100)->pluck('model'),
            'keepDays' => config('ai-assistant.log.keep_days'),
        ]);
    }

    public function show(AssistantRequest $assistantRequest): Response
    {
        $r = $assistantRequest;

        return Inertia::render('AiAssistant/Log', [
            'request' => [
                ...self::row($r), 'prompt' => $r->prompt, 'response' => $r->response, 'ip' => $r->ip_address,
                'user_agent' => $r->user_agent, 'conversation_id' => $r->conversation_id, 'provider' => $r->provider, 'model' => $r->model,
                'requested_model' => $r->requested_model, 'fallback' => $r->fallback_index, 'error' => $r->error, 'tool_calls' => $r->tool_calls ?? [],
            ],
            'changes' => AssistantChange::query()->where('request_id', $r->id)->get()->map(fn (AssistantChange $c) => $c->card())->all(),
        ]);
    }

    /** @return array{id: int, user: ?string, status: string, reason: ?string, tokens_in: int, tokens_out: int, latency_ms: ?int, created_at: string} */
    private static function row(AssistantRequest $r): array
    {
        return [
            'id' => $r->id, 'user' => $r->user_name, 'status' => $r->status, 'reason' => $r->reason(), 'tokens_in' => $r->tokens_in, 'tokens_out' => $r->tokens_out,
            'latency_ms' => $r->latency_ms, 'created_at' => $r->created_at->toIso8601String(),
        ];
    }
}
