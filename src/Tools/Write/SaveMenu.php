<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools\Write;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Sunrice\AiAssistant\Changes\ChangeRecorder;
use Sunrice\AiAssistant\Tools\AssistantTool;
use Sunrice\AiAssistant\Tools\McpBridge;
use Sunrice\AiAssistant\Tools\ToolRefusal;
use Sunrice\Cms\Ai\GetMenu as CmsGetMenu;
use Sunrice\Cms\Ai\SaveMenu as CmsSaveMenu;
use Sunrice\Cms\Models\Menu;

/** Replaces a menu's items through the CMS's own menu tool, keeping the old tree for undo. */
final class SaveMenu extends AssistantTool
{
    public function name(): string
    {
        return 'save_menu';
    }

    public function area(): string
    {
        return 'layout';
    }

    public function description(): string
    {
        return 'Replace a site menu\'s items with a tree (send every item: one left out is removed). Start from get_menu\'s items. An item has one target: entry_id, term_id, taxonomy_id, collection_id (a listing page) or url; labels by language (needed for a url); new_tab; children (three levels at most). Live on the site as soon as it\'s saved. Send the version get_menu gave.';
    }

    protected function parameters(JsonSchema $schema): array
    {
        return app(CmsSaveMenu::class)->schema($schema);
    }

    /** @return array<string, mixed> */
    protected function run(Request $request): array
    {
        $menu = Menu::query()->with('items')->where('handle', $request->string('handle')->toString())->first();
        if ($menu === null) {
            throw new ToolRefusal('No such menu. get_menu without a handle lists them.');
        }
        $before = CmsGetMenu::tree($menu->items->all(), null);
        $saved = $this->bridged(app(McpBridge::class)->call(CmsSaveMenu::class, $request->all()));
        $menu->load('items');
        $after = CmsGetMenu::tree($menu->items->all(), null);
        $old = self::lines($before);
        $new = self::lines($after);
        if ($old === $new) {
            return ['saved' => true, 'changed' => false, 'note' => 'Nothing changed.'];
        }
        $change = app(ChangeRecorder::class)->record('layout', 'menu', $this->name(), "menu:{$menu->handle}", 'Menu “'.$menu->title.'”',
            ['text' => $old], ['text' => $new], ['handle' => $menu->handle, 'items' => $before]);

        return ['saved' => true, 'changed' => true, 'version' => is_array($saved) ? ($saved['version'] ?? null) : null,
            'change_id' => $change->id, 'change' => $change->card(), 'note' => 'Done. The admin sees this change with an Undo button.'];
    }

    /**
     * The tree as lines a person reads: "Label → target", indented.
     *
     * @param  array<mixed>  $items
     */
    public static function lines(array $items, int $depth = 0): string
    {
        $lines = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $labels = is_array($item['labels'] ?? null) ? array_filter($item['labels']) : [];
            $label = $labels !== [] ? implode(' / ', $labels) : (string) ($item['title'] ?? $item['label'] ?? '(title of the page)');
            $target = match (true) {
                isset($item['url']) => (string) $item['url'],
                isset($item['entry_id']) => 'entry #'.$item['entry_id'],
                isset($item['term_id']) => 'term #'.$item['term_id'],
                isset($item['taxonomy_id']) => 'taxonomy #'.$item['taxonomy_id'],
                isset($item['collection_id']) => 'listing #'.$item['collection_id'],
                default => '',
            };
            $lines[] = str_repeat('  ', $depth).'• '.$label.($target !== '' ? ' → '.$target : '').(($item['new_tab'] ?? false) ? ' (new tab)' : '');
            if (is_array($item['children'] ?? null) && $item['children'] !== []) {
                $lines[] = self::lines($item['children'], $depth + 1);
            }
        }

        return implode("\n", array_filter($lines, fn ($line) => $line !== ''));
    }
}
