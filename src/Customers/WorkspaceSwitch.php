<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Sunrice\Admin\Activity\ActivityLog;
use Sunrice\Saas\Facades\Saas;
use Sunrice\Saas\Workspaces\Role;
use Sunrice\Saas\Workspaces\Workspace;

/**
 * Whether the assistant is on in a workspace. It keeps who turned it on, and
 * counts only while that is still the owner: after a transfer it is off until
 * the new owner agrees, without an event of saas that could be missed.
 *
 * @property int $workspace_id
 * @property int|null $enabled_by
 * @property bool $others whether members and admins may use it too
 */
final class WorkspaceSwitch extends Model
{
    protected $table = 'ai_customer_workspaces';

    protected $primaryKey = 'workspace_id';

    public $incrementing = false;

    protected $guarded = [];

    protected $casts = ['workspace_id' => 'integer', 'enabled_by' => 'integer', 'others' => 'boolean'];

    /** As it is now. One that nobody touched is off. */
    public static function of(Workspace $workspace): self
    {
        return self::query()->find($workspace->id) ?? new self(['workspace_id' => $workspace->id, 'enabled_by' => null, 'others' => false]);
    }

    public function isOnFor(Workspace $workspace): bool
    {
        return $this->enabled_by !== null && $this->workspace_id === $workspace->id && $this->enabled_by === $workspace->owner_id;
    }

    /**
     * Only the owner. Turning it on needs the app and the plan, turning it
     * off nothing.
     *
     * @throws ModelNotFoundException for someone who isn't in the workspace
     * @throws AuthorizationException for its members and admins
     */
    public static function set(?Authenticatable $user, int $workspace, bool $on, bool $others): void
    {
        DB::transaction(function () use ($user, $workspace, $on, $others): void {
            // Locked, so the owner can't change in between.
            $locked = Workspace::query()->lockForUpdate()->findOrFail($workspace);
            $role = $locked->roleOf($user) ?? throw (new ModelNotFoundException)->setModel(Workspace::class);
            $role === Role::Owner || throw new AuthorizationException;

            $switch = self::of($locked);
            $was = $switch->isOnFor($locked);
            if ($on && ! $was) {
                $problem = match (true) {
                    ! CustomerSettings::isOn() => __('The assistant is off for now.'),
                    ! Saas::for($locked->owner)->allows(AiCustomers::FEATURE) => __('Your plan does not include the assistant.'),
                    default => null,
                };
                $problem === null || throw ValidationException::withMessages(['on' => $problem]);
            }
            $othersWas = $switch->others;
            $switch->fill(['enabled_by' => $on ? $locked->owner_id : null, 'others' => $others])->save();
            if ($was !== $on || $othersWas !== $others) {
                app(ActivityLog::class)->record('updated', 'ai-customers', $locked->id, $locked->name, ['changed' => array_keys(array_filter(['assistant' => $was !== $on, 'others' => $othersWas !== $others])),
                    'values' => ['assistant' => self::change($was, $on), 'others' => self::change($othersWas, $others)]]);
            }
        }, 3);
    }

    /** @return array{from: string, to: string} */
    private static function change(bool $from, bool $to): array
    {
        return ['from' => $from ? 'on' : 'off', 'to' => $to ? 'on' : 'off'];
    }
}
