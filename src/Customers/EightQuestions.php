<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Sunrice\Admin\Users\Impersonation;
use Sunrice\AiAssistant\Settings\AssistantSettings;
use Sunrice\Saas\Facades\Saas;
use Sunrice\Saas\Workspaces\Role;
use Sunrice\Saas\Workspaces\Workspace;

/**
 * Whether somebody may use the assistant in a conversation, as it is now
 * (SPEC 4). An answer can take a minute, so nothing is kept from one time to
 * the next, not even the settings that a request remembers.
 *
 * What they may know is asked first: someone who was removed doesn't hear
 * what the plan of the owner has.
 */
final class EightQuestions
{
    /** The first no, or null when all are yes. */
    public function ask(?Authenticatable $user, Conversation $conversation): ?Refusal
    {
        CustomerSettings::refresh();

        if (! $user instanceof Model || $conversation->user_id !== $user->getKey()) {
            return Refusal::NotFound;
        }
        $closed = $this->closed();
        if ($closed !== null) {
            return $closed;
        }
        $workspace = Workspace::query()->find($conversation->workspace_id);
        $role = $workspace?->roleOf($user);
        if ($workspace === null || $role === null || ! $workspace->isActive()) {
            return Refusal::Role;
        }
        if (! $this->reachesThings($user, $workspace, $conversation->things)) {
            return Refusal::Things;
        }
        if (! Saas::for($workspace->owner)->allows(AiCustomers::FEATURE)) {
            return Refusal::Plan;
        }
        $switch = WorkspaceSwitch::of($workspace);
        if (! $switch->isOnFor($workspace)) {
            return Refusal::Workspace;
        }

        return $role === Role::Owner || $switch->others ? null : Refusal::Others;
    }

    /**
     * Those of these workspaces where they can start a chat about all of it:
     * where ask() has no no, asked for all of them at once.
     *
     * @param  EloquentCollection<int, Workspace>  $workspaces  read just now, with accessibleTo() this person: so they have a role in each
     * @return EloquentCollection<int, Workspace>
     */
    public function open(Model $user, EloquentCollection $workspaces): EloquentCollection
    {
        CustomerSettings::refresh();
        if ($this->closed() !== null) {
            return new EloquentCollection;
        }
        $switches = WorkspaceSwitch::query()->findMany($workspaces->modelKeys());
        $plans = []; // The plan is the owner's, so each of them is asked once.

        return $workspaces->load('owner')->filter(function (Workspace $workspace) use ($user, $switches, &$plans): bool {
            $switch = $switches->find($workspace->id);

            return $workspace->isActive() && $switch !== null && $switch->isOnFor($workspace)
                && ($workspace->owner_id === $user->getKey() || $switch->others)
                && ($plans[$workspace->owner_id] ??= Saas::for($workspace->owner)->allows(AiCustomers::FEATURE));
        });
    }

    /** Whether nobody can use it now, whatever it is about. */
    private function closed(): ?Refusal
    {
        return match (true) {
            app(Impersonation::class)->active() => Refusal::Impersonated,
            ! AssistantSettings::isAllowed() => Refusal::Setup,
            ! CustomerSettings::isOn() => Refusal::App,
            default => null,
        };
    }

    /**
     * Whether they may still read it. A switch, a plan or an inactive
     * workspace takes nothing away, but losing the workspace or a chosen
     * thing takes all of it.
     */
    public function mayRead(?Authenticatable $user, Conversation $conversation): bool
    {
        if (! $user instanceof Model || $conversation->user_id !== $user->getKey() || app(Impersonation::class)->active()) {
            return false;
        }
        $workspace = Workspace::query()->find($conversation->workspace_id);

        return $workspace?->roleOf($user) !== null && $this->reachesThings($user, $workspace, $conversation->things);
    }

    /** @param  array<mixed>|null  $things */
    private function reachesThings(Authenticatable $user, Workspace $workspace, ?array $things): bool
    {
        if ($things === null) {
            return true;
        }

        return $things !== [] && array_all($things, function (mixed $ids, int|string $type) use ($user, $workspace): bool {
            $entity = Saas::entities()[$type] ?? null;
            if ($entity === null || ! is_array($ids) || $ids === []) {
                return false;
            }
            $model = new $entity->model;
            $found = Saas::only($workspace, null, fn (): array => $model->newQuery()->scopes(['accessibleTo' => [$user]])->whereKey($ids)->toBase()->pluck($model->getQualifiedKeyName())->all());

            return array_diff(array_map(strval(...), $ids), array_map(strval(...), $found)) === []; // As text: MySQL finds "0" for any word.
        });
    }
}
