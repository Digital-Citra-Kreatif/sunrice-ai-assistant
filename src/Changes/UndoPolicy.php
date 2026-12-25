<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Changes;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Sunrice\Account\Profiles\Models\Profile;
use Sunrice\Admin\Media\Media;
use Sunrice\Admin\Media\MediaFolder;
use Sunrice\Admin\Panel;
use Sunrice\Admin\Resources\RegisteredResource;
use Sunrice\AiAssistant\Tools\AssistantTool;
use Sunrice\AiAssistant\Tools\McpTool;
use Sunrice\AiAssistant\Tools\ToolRegistry;
use Sunrice\Cms\Models\Blueprint;
use Sunrice\Cms\Models\Collection;
use Sunrice\Cms\Models\CollectionListing;
use Sunrice\Cms\Models\Entry;
use Sunrice\Cms\Models\EntryTranslation;
use Sunrice\Cms\Models\Fieldset;
use Sunrice\Cms\Models\GlobalValue;
use Sunrice\Cms\Models\Menu;
use Sunrice\Cms\Models\MenuItem;
use Sunrice\Cms\Models\Redirect;
use Sunrice\Cms\Models\Revision;
use Sunrice\Cms\Models\Taxonomy;
use Sunrice\Cms\Models\TaxonomyListing;
use Sunrice\Cms\Models\Term;
use Sunrice\Cms\Models\TermTranslation;
use Sunrice\Cms\Support\Access;
use Sunrice\Commerce\Catalog\Models\Product;
use Sunrice\Commerce\Catalog\Models\StockMovement;
use Sunrice\Commerce\Mcp\Tools\GetStoreSettingsTool;
use Sunrice\Commerce\Promotions\FlashSales\FlashSaleItem;
use Sunrice\Commerce\Promotions\PriceRules\PriceRuleTarget;

/**
 * What Undo may put back. The person needs the right that the change
 * itself needs: the tool that made it must be theirs to use, and each
 * record is checked as that tool checks it (into the trash: the right to
 * delete). Rows without a check of their own (revisions, a product's
 * index, stock history) belong to the change and follow it; a change in
 * which nothing is checked is refused. And nothing that has no trash is
 * deleted for good.
 */
final class UndoPolicy
{
    /** Rows that are always part of a record that was there: made with a change, and taken away with it. */
    private const PARTS = [Revision::class, MenuItem::class, GlobalValue::class, CollectionListing::class, TaxonomyListing::class,
        StockMovement::class, FlashSaleItem::class, PriceRuleTarget::class, Profile::class];

    /** What going live or offline changes of an entry. */
    private const LIVE = ['title', 'slug', 'data', 'status', 'published_at', 'live_version'];

    /** @var array<string, AssistantTool>|null */
    private ?array $tools = null;

    public function __construct(private readonly ToolRegistry $registry, private readonly Panel $panel) {}

    /** Whether this person may make the reverse change now. */
    public function allows(Journal $journal, string $toolName, Authorizable $user): bool
    {
        $tool = ($this->tools ??= $this->registry->all())[$toolName] ?? null;
        if ($tool === null || ! $tool->availableTo($user)) {
            return false;
        }
        if ($tool instanceof McpTool && $tool->checksItself()) {
            return true;
        }
        $checked = false;
        foreach ($journal->models as $row) {
            if (($row['op'] === 'created' && $this->stays($journal, $row)) || self::movedAlong($journal, $row)) {
                continue;
            }
            $allowed = $this->mayRestore($row, $toolName, $user);
            if ($allowed === false) {
                return false;
            }
            $checked = $checked || $allowed === true;
        }
        foreach ($journal->settings as $setting) {
            if (! $this->mayChangeSetting($setting, $user)) {
                return false;
            }
            $checked = true;
        }

        // A CMS template goes back through the CMS's own tool, which was checked above.
        return $checked || $journal->files !== [];
    }

    /** Whether taking this change back would delete a record that has no trash. */
    public function deletesForGood(Journal $journal): bool
    {
        foreach ($journal->models as $row) {
            if ($row['op'] === 'created' && $this->isRecord($journal, $row) && ! self::hasTrash($row)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether this created row stays: with the new record it belongs to, which goes to the trash and is whole when
     * restored, or with a product that this publish made, which Commerce keeps while its entry is off the site.
     *
     * @param  array<string, mixed>  $row
     */
    public function stays(Journal $journal, array $row): bool
    {
        return (self::newTable($journal) !== null && ! $this->isRecord($journal, $row))
            || (str_starts_with((string) $row['class'], 'Sunrice\\Commerce\\Catalog\\')
                && array_any($journal->models, fn (array $m): bool => $m['op'] === 'created' && $m['class'] === Product::class));
    }

    /** @param  array<string, mixed>  $row */
    private function isRecord(Journal $journal, array $row): bool
    {
        return $row['table'] === self::newTable($journal) || ($this->resources((string) $row['table']) !== [] && ! self::movedAlong($journal, $row));
    }

    /**
     * Whether this row is a redirect that came or went with an entry's address.
     *
     * @param  array<string, mixed>  $row
     */
    private static function movedAlong(Journal $journal, array $row): bool
    {
        return $row['table'] === (new Redirect)->getTable() && in_array((new EntryTranslation)->getTable(), array_column($journal->models, 'table'), true);
    }

    /** The table of the record this change made: that of the first row, unless it changed something that was there. */
    private static function newTable(Journal $journal): ?string
    {
        $first = $journal->models[0] ?? null;

        return $first !== null && $first['op'] === 'created' && ! in_array($first['class'], self::PARTS, true) ? (string) $first['table'] : null;
    }

    /** @param  array<string, mixed>  $row */
    private static function hasTrash(array $row): bool
    {
        return in_array(SoftDeletes::class, class_uses_recursive((string) $row['class']), true);
    }

    /**
     * The tool's own check of this row (by its table: a query update has no
     * model); null for a row without one.
     *
     * @param  array<string, mixed>  $row
     */
    private function mayRestore(array $row, string $tool, Authorizable $user): ?bool
    {
        // Undo takes what was made to the trash, or in or out of it: that is the right to delete.
        $trash = $row['op'] === 'created' || array_key_exists('deleted_at', (array) $row['after']);
        $ability = $trash ? 'delete' : 'update';

        return match ((string) $row['table']) {
            (new Entry)->getTable(), (new EntryTranslation)->getTable() => $this->mayRestoreEntry($row, $tool, $ability, $user),
            (new Term)->getTable() => $this->mayRestoreTerm($row['key'], $ability, $user),
            (new TermTranslation)->getTable() => $this->mayRestoreTerm(self::value($row, 'term_id', TermTranslation::class), 'update', $user),
            (new CollectionListing)->getTable() => ($collection = Collection::query()->find(self::value($row, 'collection_id', CollectionListing::class))) !== null
                && Access::entries($user, 'update', $collection),
            (new TaxonomyListing)->getTable() => ($taxonomy = Taxonomy::query()->find(self::value($row, 'taxonomy_id', TaxonomyListing::class))) !== null
                && Access::terms($user, 'update', $taxonomy),
            (new GlobalValue)->getTable() => $user->can('cms.globals.update'),
            (new MenuItem)->getTable() => $user->can('cms.menus.update'),
            // Its links; a menu's own title and handle are a record's (save_record).
            (new Menu)->getTable() => in_array($tool, ['cms_save_menu', 'cms_reorder'], true) ? $user->can('cms.menus.update') : $this->mayRestoreRecord($row, $ability, $user),
            (new Blueprint)->getTable() => $user->can('cms.blueprints.update'),
            (new Fieldset)->getTable() => $user->can('cms.fieldsets.update'),
            (new Media)->getTable() => $user->can('sunrice.media.'.$ability),
            (new MediaFolder)->getTable() => $user->can('sunrice.media.update'),
            // What an account's screen saves beside the user.
            (new Profile)->getTable() => $this->mayRestoreRecord(['table' => (new ($this->panel->getUserModel()))->getTable(), 'key' => self::value($row, 'user_id', Profile::class)] + $row, 'update', $user),
            default => $this->mayRestoreRecord($row, $ability, $user),
        };
    }

    /** @param  array<string, mixed>  $row */
    private function mayRestoreEntry(array $row, string $tool, string $ability, Authorizable $user): bool
    {
        $isEntry = $row['table'] === (new Entry)->getTable();
        $entry = Entry::withTrashed()->with('collection')->find($isEntry ? $row['key'] : self::value($row, 'entry_id', EntryTranslation::class));
        if ($entry === null) {
            return false;
        }
        if ($tool === 'cms_reorder') {
            return Access::entries($user, 'update', $entry->collection);
        }
        $locale = $isEntry ? null : self::value($row, 'locale', EntryTranslation::class);
        $columns = array_keys((array) $row['before'] + (array) $row['after']);
        $publishes = ! $isEntry && $row['op'] === 'updated' && array_intersect($columns, self::LIVE) !== [];

        return (in_array($tool, ['cms_publish_entry', 'cms_unpublish_entry'], true) || Access::entries($user, $ability, $entry->collection, $entry, $locale))
            && (! $publishes || Access::entries($user, 'publish', $entry->collection));
    }

    private function mayRestoreTerm(mixed $id, string $ability, Authorizable $user): bool
    {
        $taxonomy = Term::withTrashed()->with('taxonomy')->find($id)?->taxonomy;

        return $taxonomy !== null && Access::terms($user, $ability, $taxonomy);
    }

    /**
     * A record of the panel: on a screen that shows it to this person, with the right to change (or delete) it.
     *
     * @param  array<string, mixed>  $row
     */
    private function mayRestoreRecord(array $row, string $ability, Authorizable $user): ?bool
    {
        $resources = $this->resources((string) $row['table']);
        foreach ($resources as $resource) {
            if (! $resource->allows($user, 'view') || ! $resource->allows($user, $ability)) {
                continue;
            }
            $record = $resource->class::query()->withoutGlobalScope(SoftDeletingScope::class)->whereKey($row['key'])->first();
            // Their own email address takes their password, on the screen.
            if ($record instanceof Model && $user instanceof Model && $record->is($user) && array_key_exists('email', (array) $row['before'] + (array) $row['after'])) {
                return false;
            }
            if ($record instanceof Model && $resource->allows($user, $ability, $record)) {
                return true;
            }
        }

        return $resources === [] ? null : false;
    }

    /** @return list<RegisteredResource> the panel's screens for the records of this table */
    private function resources(string $table): array
    {
        return array_values(array_filter($this->panel->getResources(), fn (RegisteredResource $resource): bool => $resource->blankModel()->getTable() === $table));
    }

    /**
     * The permission of the section it is in: the store's settings are one
     * row for all sections, and more sections of the panel can share one.
     *
     * @param  array{key: string, before: string|null, after: string|null}  $setting
     */
    private function mayChangeSetting(array $setting, Authorizable $user): bool
    {
        $before = (array) json_decode((string) $setting['before'], true);
        $after = (array) json_decode((string) $setting['after'], true);
        if ($setting['key'] === 'commerce') {
            return array_diff_key(array_flip(self::changed((array) ($before['values'] ?? []), (array) ($after['values'] ?? []))), GetStoreSettingsTool::sections()) === [];
        }
        $changed = self::changed($before, $after);
        $allowed = false;
        foreach ($this->panel->settingsForAgents() as $section) {
            if ($section->class::key() !== $setting['key']) {
                continue;
            }
            if ($section->allows($user)) {
                $allowed = true;
            } elseif (array_intersect($changed, array_column($section->fields(), 'name')) !== []) {
                return false;
            }
        }

        return $allowed;
    }

    /**
     * @param  array<mixed>  $before
     * @param  array<mixed>  $after
     * @return list<string>
     */
    private static function changed(array $before, array $after): array
    {
        return array_values(array_map(strval(...), array_filter(array_keys($before + $after), fn (int|string $key): bool => ($before[$key] ?? null) !== ($after[$key] ?? null))));
    }

    /**
     * A column the change may not have touched: from the change, else as it is now.
     *
     * @param  array<string, mixed>  $row
     * @param  class-string<Model>  $model
     */
    private static function value(array $row, string $column, string $model): mixed
    {
        return $row['after'][$column] ?? $row['before'][$column] ?? $model::query()->whereKey($row['key'])->value($column);
    }
}
