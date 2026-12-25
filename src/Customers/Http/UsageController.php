<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers\Http;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;
use Sunrice\Admin\Panel;
use Sunrice\AiAssistant\Customers\AiCustomers;
use Sunrice\AiAssistant\Customers\CreditLedger;
use Sunrice\AiAssistant\Customers\CustomerSettings;

/** What customers used in a month, for staff: numbers, and never what anybody wrote. */
final class UsageController
{
    private const PER_PAGE = 50;

    public function __invoke(Request $request, CreditLedger $ledger, CustomerSettings $settings): Response
    {
        abort_unless(AiCustomers::hasTables(), 404);
        $ledger->expire();
        $current = CreditLedger::month(now());
        $months = DB::table('ai_customer_usage')->where('owner_id', 0)->orderByDesc('month')->pluck('month')->push($current)->unique()->sortDesc()->values()->all();
        $month = in_array($request->query('month'), $months, true) ? $request->query('month') : $current;

        $steps = fn () => DB::table('ai_customer_requests')->where('month', $month);
        // A step without a price isn't free: how many there are is said next to the cost.
        $sums = 'count(*) as steps, sum(credits) as credits, sum(cost) as cost, sum(case when cost is null and status <> \'held\' then 1 else 0 end) as unpriced';
        $all = $steps()->selectRaw("{$sums}, sum(case when status = 'expired' then 1 else 0 end) as expired, sum(case when error is not null then 1 else 0 end) as failed, sum(case when credits > held then 1 else 0 end) as dearer")->first();
        $row = DB::table('ai_customer_usage')->where('owner_id', 0)->where('month', $month)->first(['used', 'held']);
        $owners = $steps()->selectRaw("owner_id, {$sums}")->groupBy('owner_id')->orderByDesc('credits')->orderBy('owner_id')->limit(self::PER_PAGE)->get();
        $log = $steps()->orderByDesc('id')->paginate(self::PER_PAGE, ['id', 'created_at', 'owner_id', 'workspace_id', 'model', 'credits', 'held', 'cost', 'status', 'error'])->withQueryString();

        $people = $this->names((new (app(Panel::class)->getUserModel()))->getTable(), $owners->pluck('owner_id')->merge($log->pluck('owner_id')));
        $workspaces = $this->names('saas_workspaces', $log->pluck('workspace_id'));

        return Inertia::render('AiCustomers/Usage', [
            'month' => $month,
            'months' => $months,
            'currency' => config('ai-assistant.customers.currency'),
            'ceiling' => $month === $current ? $settings->ceiling : null,
            'used' => (int) ($row->used ?? 0),
            'held' => (int) ($row->held ?? 0),
            'totals' => [...self::numbers($all), 'expired' => (int) ($all->expired ?? 0), 'failed' => (int) ($all->failed ?? 0), 'over' => (int) ($all->dearer ?? 0)],
            'owners' => $owners->map(fn (stdClass $owner): array => ['id' => (int) $owner->owner_id, 'name' => $people[$owner->owner_id] ?? "#{$owner->owner_id}", ...self::numbers($owner)])->all(),
            'log' => $log->through(fn (stdClass $step): array => [
                'id' => (int) $step->id, 'at' => $step->created_at === null ? null : now()->parse($step->created_at)->toIso8601String(),
                'owner' => $people[$step->owner_id] ?? "#{$step->owner_id}", 'workspace' => $workspaces[$step->workspace_id] ?? "#{$step->workspace_id}",
                'model' => $step->model, 'credits' => (int) ($step->status === 'held' ? $step->held : $step->credits), 'cost' => $step->cost === null ? null : (float) $step->cost,
                'status' => $step->status === 'settled' && $step->error !== null ? 'failed' : $step->status,
            ]),
        ]);
    }

    /** @return array{steps: int, credits: int, cost: float|null, unpriced: int} */
    private static function numbers(?stdClass $row): array
    {
        return ['steps' => (int) ($row->steps ?? 0), 'credits' => (int) ($row->credits ?? 0), 'cost' => ($row->cost ?? null) === null ? null : (float) $row->cost, 'unpriced' => (int) ($row->unpriced ?? 0)];
    }

    /**
     * @param  Collection<int, mixed>  $ids
     * @return Collection<array-key, mixed>
     */
    private function names(string $table, Collection $ids): Collection
    {
        return DB::table($table)->whereIn('id', $ids->unique()->values())->pluck('name', 'id');
    }
}
