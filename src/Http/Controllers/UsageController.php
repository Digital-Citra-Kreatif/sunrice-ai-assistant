<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Sunrice\AiAssistant\Limits\UsageLimiter;
use Sunrice\AiAssistant\Models\AssistantRequest;

/** Administration → AI usage: tokens and requests this month, per day, per admin and per model, against the limits. */
final class UsageController
{
    public function __invoke(Request $request, UsageLimiter $limiter): Response
    {
        $start = now()->startOfMonth();
        $counted = fn () => AssistantRequest::query()->where('counts_toward_limits', true);
        $daily = $counted()->where('created_at', '>=', now()->subDays(29)->startOfDay())
            ->get(['created_at', 'tokens_in', 'tokens_out', 'status'])
            ->groupBy(fn (AssistantRequest $r) => $r->created_at->toDateString());
        $days = [];
        for ($i = 29; $i >= 0; $i--) {
            $date = now()->subDays($i)->toDateString();
            $rows = $daily->get($date, collect());
            $days[] = ['date' => $date, 'requests' => $rows->count(), 'tokens' => (int) $rows->sum(fn ($r) => $r->tokens_in + $r->tokens_out)];
        }
        $month = $counted()->where('created_at', '>=', $start);
        $group = fn (string $column) => (clone $month)->selectRaw("{$column} as name, COUNT(*) as requests, COALESCE(SUM(tokens_in), 0) as tokens_in, COALESCE(SUM(tokens_out), 0) as tokens_out, COALESCE(SUM(tokens_in + tokens_out), 0) as tokens")
            ->groupBy($column)->orderByDesc('tokens')->limit(50)->get()
            ->map(fn ($r) => ['name' => $r->name ?? '—', 'requests' => (int) $r->getAttribute('requests'), 'tokens_in' => (int) $r->tokens_in, 'tokens_out' => (int) $r->tokens_out])->all();
        $statuses = (clone $month)->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $excluded = AssistantRequest::query()->where('created_at', '>=', $start)->where('counts_toward_limits', false)->count();

        return Inertia::render('AiAssistant/Usage', [
            'month' => Carbon::now()->format('F Y'),
            'usage' => $limiter->usage($request->user()),
            'days' => $days,
            'byUser' => $group('user_name'),
            'byModel' => $group('model'),
            'statuses' => $statuses,
            'excluded' => $excluded,
        ]);
    }
}
