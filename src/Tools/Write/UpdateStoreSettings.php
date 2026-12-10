<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools\Write;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Sunrice\AiAssistant\Changes\ChangeRecorder;
use Sunrice\AiAssistant\Guard\Redactor;
use Sunrice\AiAssistant\Support\Diff;
use Sunrice\AiAssistant\Tools\AssistantTool;
use Sunrice\AiAssistant\Tools\McpBridge;
use Sunrice\AiAssistant\Tools\ToolRefusal;
use Sunrice\Commerce\Mcp\Tools\UpdateStoreSettingsTool;
use Sunrice\Commerce\Settings\StoreSettings;

/** Changes store settings through Commerce's own settings tool, keeping the old values for undo. Secrets are never changed. */
final class UpdateStoreSettings extends AssistantTool
{
    public function name(): string
    {
        return 'update_store_settings';
    }

    public function area(): string
    {
        return 'settings';
    }

    public function description(): string
    {
        return 'Change store settings in one section (get_store_settings lists the sections and their fields): send only the values that change. Validated like the admin form. Never passwords, keys or other secrets.';
    }

    protected function parameters(JsonSchema $schema): array
    {
        return app(UpdateStoreSettingsTool::class)->schema($schema);
    }

    /** @return array<string, mixed> */
    protected function run(Request $request): array
    {
        $section = $request->string('section')->toString();
        $values = $request->array('values');
        if ($section === '' || $values === []) {
            throw new ToolRefusal('Give the section and the values to change.');
        }
        foreach (array_keys(Diff::flatten($values)) as $field) {
            if (Redactor::data('x', (string) $field) === Redactor::MASK || Redactor::data('x', (string) last(explode('.', (string) $field))) === Redactor::MASK) {
                throw new ToolRefusal('The assistant doesn\'t change passwords, keys or other secrets. The admin changes those in Settings.');
            }
        }
        $settings = app(StoreSettings::class);
        $current = (array) $settings->section($section);
        $before = array_intersect_key($current, $values);
        $this->bridged(app(McpBridge::class)->call(UpdateStoreSettingsTool::class, ['section' => $section, 'values' => $values]));
        app()->forgetInstance(StoreSettings::class);
        $after = array_intersect_key((array) app(StoreSettings::class)->section($section), $values);
        $rows = Diff::rows($before, $after);
        if ($rows === []) {
            return ['saved' => true, 'changed' => false, 'note' => 'Nothing changed.'];
        }
        $change = app(ChangeRecorder::class)->record('settings', 'settings', $this->name(), "settings:{$section}", 'Store settings: '.$section,
            ['rows' => $rows], [], ['section' => $section, 'values' => $before]);

        return ['saved' => true, 'changed' => true, 'changes' => $rows, 'change_id' => $change->id, 'change' => $change->card(),
            'note' => 'Done. The admin sees this change with an Undo button.'];
    }
}
