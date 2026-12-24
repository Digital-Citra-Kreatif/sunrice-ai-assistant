<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers\Http;

use Illuminate\Database\Query\Builder as Query;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use stdClass;
use Sunrice\Admin\Panel;
use Sunrice\AiAssistant\Customers\AiCustomers;
use Sunrice\AiAssistant\Customers\Companies;
use Sunrice\AiAssistant\Customers\CreditLedger;
use Sunrice\AiAssistant\Customers\CustomerSettings;
use Sunrice\AiAssistant\Customers\WorkspaceSwitch;
use Sunrice\Saas\Facades\Saas;
use Sunrice\Saas\Workspaces\Workspace;

/** Where an owner turns the assistant on, for each of their workspaces. */
final class WorkspacesController
{
    private const PER_PAGE = 25;

    public function index(Request $request, CustomerSettings $settings): Response
    {
        $user = $request->user();
        $page = Workspace::query()->accessibleTo($user)->where('owner_id', $user?->getAuthIdentifier())->orderBy('name')->orderBy('id')->paginate(self::PER_PAGE);
        $switches = WorkspaceSwitch::query()->findMany($page->pluck('id'))->keyBy('workspace_id');

        return Inertia::render('AiCustomers/Workspaces', [
            'workspaces' => $page->through(function (Workspace $workspace) use ($switches): array {
                $switch = $switches->get($workspace->id);
                $on = $switch?->isOnFor($workspace) ?? false;

                return ['id' => $workspace->id, 'name' => $workspace->name, 'on' => $on, 'others' => $on && $switch->others];
            }),
            'open' => CustomerSettings::isOn(),
            'included' => Saas::for($user)->allows(AiCustomers::FEATURE),
            'companies' => Companies::behind($settings->chain()),
        ]);
    }

    /**
     * Who used how much of the owner's credits here: numbers, and never what
     * anybody asked. Only what this owner paid for, so not of one before.
     */
    public function usage(Request $request, CreditLedger $ledger, int $workspace): Response
    {
        $found = Workspace::query()->accessibleTo($request->user())->where('owner_id', $request->user()?->getAuthIdentifier())->findOrFail($workspace);
        $ledger->expire();
        $current = CreditLedger::month(now());
        $steps = fn (): Query => DB::table('ai_customer_requests')->where('workspace_id', $found->id)->where('owner_id', $found->owner_id)->where('status', '!=', 'held');
        $months = $steps()->distinct()->orderByDesc('month')->pluck('month')->push($current)->unique()->sortDesc()->values()->all();
        $month = in_array($request->query('month'), $months, true) ? $request->query('month') : $current;
        $people = $steps()->where('month', $month)->selectRaw('user_id, sum(credits) as credits')->groupBy('user_id')->orderByDesc('credits')->orderBy('user_id')->get();
        $names = DB::table((new (app(Panel::class)->getUserModel()))->getTable())->whereIn('id', $people->pluck('user_id')->filter())->pluck('name', 'id');

        return Inertia::render('AiCustomers/People', [
            'workspace' => ['id' => $found->id, 'name' => $found->name],
            'month' => $month,
            'months' => $months,
            'people' => $people->map(fn (stdClass $row): array => ['name' => $names[$row->user_id] ?? __('Someone whose account is gone'), 'credits' => (int) $row->credits])->all(),
            'total' => (int) $people->sum('credits'),
        ]);
    }

    public function update(Request $request, int $workspace): RedirectResponse
    {
        $values = $request->validate(['on' => ['required', 'boolean'], 'others' => ['required', 'boolean']]);
        WorkspaceSwitch::set($request->user(), $workspace, (bool) $values['on'], $values['on'] && $values['others']);

        return back()->with('success', __('Saved.'));
    }
}
