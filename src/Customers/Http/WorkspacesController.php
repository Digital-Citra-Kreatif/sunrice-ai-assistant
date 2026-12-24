<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers\Http;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Sunrice\AiAssistant\Customers\AiCustomers;
use Sunrice\AiAssistant\Customers\Companies;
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

    public function update(Request $request, int $workspace): RedirectResponse
    {
        $values = $request->validate(['on' => ['required', 'boolean'], 'others' => ['required', 'boolean']]);
        WorkspaceSwitch::set($request->user(), $workspace, (bool) $values['on'], $values['on'] && $values['others']);

        return back()->with('success', __('Saved.'));
    }
}
