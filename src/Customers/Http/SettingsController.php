<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers\Http;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Sunrice\Admin\Actions\Settings\SaveSettings;
use Sunrice\Admin\Panel;
use Sunrice\AiAssistant\Agent\ModelChain;
use Sunrice\AiAssistant\Customers\Companies;
use Sunrice\AiAssistant\Customers\Credits;
use Sunrice\AiAssistant\Customers\CustomerSettings;
use Sunrice\AiAssistant\Settings\AssistantSettings;

/** Settings → AI for customers. The panel asks for the permission. */
final class SettingsController
{
    public function edit(Request $request, Panel $panel, ModelChain $models, CustomerSettings $now): Response
    {
        $tiers = [];
        foreach ($models->options() as $option) {
            $chain = $models->chain($option['key']);
            $tiers[] = [...$option, 'companies' => Companies::behind($chain), 'free' => Companies::haveFree($chain), 'answer' => Credits::forAnAnswer($chain)];
        }

        return Inertia::render('AiCustomers/Settings', [
            'values' => ['enabled' => $now->enabled, 'tier' => $models->allowed($now->tier) ? $now->tier : null, 'ceiling' => $now->ceiling, 'keepDays' => $now->keepDays],
            'tiers' => $tiers,
            'allowed' => AssistantSettings::isAllowed(),
            'on' => CustomerSettings::isOn(),
            'settingsNav' => $panel->settingsNavigation($request->user()),
        ]);
    }

    public function update(Request $request, ModelChain $models, CustomerSettings $now, SaveSettings $save): RedirectResponse
    {
        $on = $request->boolean('enabled');
        $usable = array_column(array_filter($models->options(), fn (array $option): bool => $option['available']), 'key');
        $values = $request->validate([
            'enabled' => ['required', 'boolean'],
            'tier' => [$on ? 'required' : 'nullable', 'string', Rule::in($on ? $usable : array_keys($models->tiers()))],
            'ceiling' => [$on ? 'required' : 'nullable', 'integer', 'min:1', 'max:1000000000'],
            'keepDays' => ['present', 'nullable', 'integer', 'min:1', 'max:3650'],
        ], [
            'tier.*' => __('Choose a model that works before you turn it on.'),
            'ceiling.required' => __('Fill in a limit before you turn it on.'),
            'ceiling.*' => __('Use a whole number from 1 to 1,000,000,000.'),
            'keepDays.*' => __('Use a whole number from 1 to 3,650, or leave it empty.'),
        ]);
        $number = fn (string $key): ?int => ($values[$key] ?? null) === null ? null : (int) $values[$key];
        $save->handle($now, ['enabled' => $on, 'tier' => $values['tier'] ?? null, 'ceiling' => $number('ceiling'), 'keepDays' => $number('keepDays')]);

        return back()->with('success', __('Saved.'));
    }
}
