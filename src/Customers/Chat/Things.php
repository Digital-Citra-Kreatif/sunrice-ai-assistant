<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers\Chat;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Sunrice\Admin\Panel;
use Sunrice\Admin\Resources\Tables\Column;
use Sunrice\Admin\Resources\Tables\Table;
use Sunrice\AiAssistant\Customers\Conversation;
use Sunrice\Saas\CustomerResource;
use Sunrice\Saas\Entity;
use Sunrice\Saas\Facades\Saas;

/** The entities of a workspace by name, as its resource shows them to who is signed in. */
final class Things
{
    /** For each type in a chat, at most. */
    public const MOST = 50;

    /**
     * What a new chat can be about, each type with its first ones by name.
     *
     * @return list<array{type: string, label: string, items: list<array{id: int|string, name: string}>, more: bool}>
     */
    public static function in(int $workspace, string $search = ''): array
    {
        $found = [];
        foreach (Saas::entities() as $type => $entity) {
            $resource = self::resource($entity);
            if ($resource === null) {
                continue; // Nothing to show it with.
            }
            $items = Saas::only($workspace, null, function () use ($resource, $search): array {
                $query = self::live($resource::query());
                $columns = array_filter($resource::table(new Table)->getColumns(), fn (Column $column): bool => $column->isSearchable() && ! str_contains($column->name, '.'));
                if ($search !== '' && $columns !== []) {
                    $query->where(function (Builder $where) use ($columns, $search): void {
                        foreach ($columns as $column) {
                            $where->orWhereLike($where->qualifyColumn($column->name), '%'.addcslashes($search, '\\%_').'%');
                        }
                    });
                }
                $first = array_first($columns);
                $first === null ? $query->orderByDesc($query->getModel()->getQualifiedKeyName()) : $query->orderBy($query->qualifyColumn($first->name));

                return self::named($resource, $query->limit(self::MOST + 1)->get()->all());
            });
            $found[] = ['type' => $type, 'label' => __($entity->label), 'items' => array_slice($items, 0, self::MOST), 'more' => count($items) > self::MOST];
        }

        return $found;
    }

    /** @return list<array{label: string, names: list<string>}>|null what was chosen for a chat, null for the whole workspace */
    public static function of(Conversation $chat): ?array
    {
        if ($chat->things === null) {
            return null;
        }
        $found = [];
        foreach ($chat->things as $type => $ids) {
            $entity = Saas::entities()[$type] ?? null;
            $resource = $entity === null ? null : self::resource($entity);
            $names = $resource === null ? array_map(fn (int|string $id): string => "#{$id}", $ids)
                : array_column(Saas::only($chat->workspace_id, $chat->things, fn (): array => self::named($resource, self::live($resource::query())->whereKey($ids)->get()->all())), 'name');
            $found[] = ['label' => __($entity->label ?? $type), 'names' => $names];
        }

        return $found;
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @return Builder<covariant Model>
     */
    private static function live(Builder $query): Builder
    {
        $trash = Entity::trashColumn($query->getModel());

        return $query->when($trash !== null, fn (Builder $query) => $query->whereNull($query->qualifyColumn((string) $trash)));
    }

    /**
     * @param  class-string<CustomerResource>  $resource
     * @param  array<Model>  $records
     * @return list<array{id: int|string, name: string}>
     */
    private static function named(string $resource, array $records): array
    {
        return array_values(array_map(fn (Model $record): array => ['id' => $record->getKey(), 'name' => Str::limit(Str::squish($resource::title($record)), 100)], $records));
    }

    /** @return class-string<CustomerResource>|null */
    private static function resource(Entity $entity): ?string
    {
        foreach (app(Panel::class)->getResources() as $resource) {
            if (is_subclass_of($resource->class, CustomerResource::class) && $resource->class::model() === $entity->model) {
                return $resource->class;
            }
        }

        return null;
    }
}
