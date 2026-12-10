<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools\Write;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Sunrice\AiAssistant\Changes\ChangeRecorder;
use Sunrice\AiAssistant\Changes\EntrySnapshot;
use Sunrice\AiAssistant\Support\Diff;
use Sunrice\AiAssistant\Tools\AssistantTool;
use Sunrice\AiAssistant\Tools\McpBridge;
use Sunrice\AiAssistant\Tools\ToolRefusal;
use Sunrice\Cms\Ai\SaveEntry;
use Sunrice\Cms\Models\Entry;
use Sunrice\Cms\Models\EntryTranslation;
use Sunrice\Cms\Support\Seo;

/**
 * Changes an entry through the CMS's own entry tool (cms_save_entry: the
 * admin's permissions, the editor's validation, the activity log), after
 * keeping what it was, so the change can be undone. Creating and trashing
 * entries aren't offered.
 */
abstract class EntryWriteTool extends AssistantTool
{
    /** Whether the entry's collection is one this tool changes. */
    abstract protected function accepts(Entry $entry): bool;

    abstract protected function wrongKind(): string;

    protected function noun(): string
    {
        return 'Entry';
    }

    protected function parameters(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('The entry id.')->required(),
            'locale' => $schema->string()->description('The language to change; the main one when left out.'),
            'title' => $schema->string(),
            'slug' => $schema->string(),
            'data' => $schema->object()->description('Field handle => new value. Only the fields sent change.'),
            Seo::KEY => $schema->object()->description('SEO: title, description, image (a media id), noindex.'),
            'publish' => $schema->boolean()->description('Leave out to keep it as it is: a published entry goes live with the change, a draft stays a draft. true publishes a draft too; false saves a published entry\'s change as a draft only.'),
        ];
    }

    protected function run(Request $request): mixed
    {
        $id = $request->integer('id');
        $entry = Entry::query()->with('collection', 'translations')->find($id);
        if ($entry === null || ! $this->accepts($entry)) {
            throw new ToolRefusal($entry === null ? 'No such entry.' : $this->wrongKind());
        }
        $locale = $request->string('locale')->toString();
        $translation = $locale !== '' ? $entry->translation($locale) : $entry->mainTranslation();
        if (! $translation instanceof EntryTranslation) {
            throw new ToolRefusal('The entry has no translation in that language.');
        }
        $before = EntrySnapshot::of($translation);

        $arguments = array_intersect_key($request->all(), array_flip(['title', 'slug', 'data', Seo::KEY]));
        $arguments['id'] = $entry->id;
        if ($locale !== '') {
            $arguments['locale'] = $locale;
        }
        // Changes apply directly: a live entry goes live again with the edit,
        // a draft stays a draft, unless the admin asked otherwise.
        $publish = isset($request['publish']) ? $request->boolean('publish') : $before['status'] === EntryTranslation::PUBLISHED;
        if ($publish) {
            $arguments['publish'] = true;
        }
        $saved = $this->bridged(app(McpBridge::class)->call(SaveEntry::class, $arguments));

        $after = EntrySnapshot::of($translation);
        if ($after === $before) {
            return ['saved' => true, 'changed' => false, 'note' => 'Nothing changed: no field was sent, or the values sent are the ones it already has. Fields go in "data" as JSON text, e.g. {"excerpt": "New text"}; title and slug are their own parameters.'];
        }
        $rows = Diff::rows(EntrySnapshot::visible($before), EntrySnapshot::visible($after));
        $title = (string) ($after['draft']['title'] ?? $before['draft']['title'] ?? '#'.$entry->id);
        $change = app(ChangeRecorder::class)->record(
            (string) $this->area(), 'entry', $this->name(), "entry:{$entry->id}:{$translation->locale}",
            $this->noun().' “'.$title.'”'.($translation->isMain() ? '' : " ({$translation->locale})"),
            ['rows' => $rows, 'published' => $before['status'] === EntryTranslation::PUBLISHED],
            ['published' => $after['status'] === EntryTranslation::PUBLISHED, 'live' => $publish, 'url' => is_array($saved) ? ($saved['url'] ?? null) : null],
            $before,
        );

        return ['saved' => true, 'changed' => true, 'published' => $after['status'] === EntryTranslation::PUBLISHED,
            'changes' => $rows, 'change_id' => $change->id, 'change' => $change->card(),
            'live' => $publish,
            'note' => $publish ? 'Done and live on the site. The admin sees this change with an Undo button.'
                : 'Saved as a draft: the site doesn\'t show it until it\'s published. The admin sees this change with an Undo button.'];
    }
}
