<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Sunrice\Saas\Facades\Saas;

/**
 * A net under the boundary, for a tool that starts from the model
 * (`Site::find($id)`): while a call runs, a record of an entity type from
 * outside the conversation ends it. It sees records that Eloquent loads, and
 * not count(), pluck() or DB::table(). The boundary itself is Saas::only().
 */
final class ScopeGuard
{
    /** The scope of the call that runs now. */
    private static ?Conversation $now = null;

    private static bool $broken = false;

    /**
     * @template T
     *
     * @param  Closure(): T  $call
     * @return T
     *
     * @throws OutsideScope also when the call caught it itself
     */
    public static function during(Conversation $conversation, Closure $call): mixed
    {
        [$before, $wasBroken] = [self::$now, self::$broken];
        [self::$now, self::$broken] = [$conversation, false];
        try {
            $answer = $call();

            return self::$broken ? throw new OutsideScope : $answer;
        } finally {
            [self::$now, self::$broken] = [$before, $wasBroken];
        }
    }

    /** For every record that Eloquent loads. */
    public static function look(Model $record): void
    {
        $scope = self::$now;
        if ($scope === null) {
            return;
        }
        $type = array_find_key(Saas::entities(), fn ($entity): bool => $record instanceof $entity->model);
        if ($type !== null && ! self::holds($scope, $type, $record)) {
            self::$broken = true;

            throw new OutsideScope;
        }
    }

    private static function holds(Conversation $scope, string $type, Model $record): bool
    {
        $has = $record->getAttributes();
        $key = $has[$record->getKeyName()] ?? null;
        if ($key === null) {
            return false; // Loaded without its id, so nobody can tell whose it is.
        }
        $inWorkspace = array_key_exists('workspace_id', $has)
            ? (string) $has['workspace_id'] === (string) $scope->workspace_id
            : Saas::entities()[$type]->in($scope->workspace_id)->whereKey($key)->toBase()->exists();

        return $inWorkspace && ($scope->things === null || in_array((string) $key, array_map(strval(...), $scope->things[$type] ?? []), true));
    }
}
