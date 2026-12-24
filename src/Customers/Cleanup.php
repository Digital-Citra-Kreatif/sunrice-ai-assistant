<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Ai\Models\Conversation as LaravelConversation;
use Laravel\Ai\Models\ConversationMessage;
use Sunrice\Admin\Panel;
use Sunrice\AiAssistant\Attachments\Attachment;
use Sunrice\Saas\Facades\Saas;
use Sunrice\Saas\Workspaces\EntityAbility;
use Sunrice\Saas\Workspaces\Role;

/**
 * What customers wrote, deleted when its time has come, by the daily
 * ai-assistant:prune. It runs in every mode: also in an app that is single
 * tenant again, or without sunrice/saas.
 */
final class Cleanup
{
    /** How long the text of someone who lost the workspace waits, in case they get it back. */
    public const UNREACHABLE_DAYS = 30;

    /** @return int how many conversations were deleted */
    public function run(): int
    {
        AiCustomers::exist() && $this->markUnreachable();
        $keep = app(CustomerSettings::class)->keepDays;
        $deleted = $keep === null ? 0 : $this->delete(Conversation::query()->where('updated_at', '<', now()->subDays($keep)));
        $deleted += $this->delete(Conversation::query()->where('unreachable_since', '<', now()->subDays(self::UNREACHABLE_DAYS)));
        foreach ($this->gonePeople() as $person) {
            $deleted += $this->forget($person);
        }
        if (Schema::hasTable('saas_workspaces')) {
            $deleted += $this->delete(Conversation::query()->whereNotExists(self::workspaceOf('ai_customer_conversations')));
            // Also those of an owner before: the one of now has to agree, and if it goes back, so has the first.
            DB::table('ai_customer_workspaces')->whereNotExists(self::workspaceOf('ai_customer_workspaces')->whereColumn('saas_workspaces.owner_id', 'ai_customer_workspaces.enabled_by'))->delete();
        }
        DB::table('ai_customer_confirmations')->where('expires_at', '<', now()->subDay())->delete();
        $this->deleteNumbers();

        return $deleted;
    }

    /** Text, cards and files of a person. The numbers stay, without them. */
    public function forget(int $person): int
    {
        $deleted = $this->delete(Conversation::query()->where('user_id', $person));
        DB::table('ai_customer_confirmations')->where('user_id', $person)->delete();
        DB::table('ai_customer_requests')->where('user_id', $person)->update(['user_id' => null]);

        return $deleted;
    }

    /** @param  Builder<Conversation>  $which */
    public function delete(Builder $which): int
    {
        $deleted = 0;
        $which->clone()->select('id')->chunkById(500, function (Collection $rows) use ($which, &$deleted): void {
            foreach ($rows as $row) {
                $deleted += (int) DB::transaction(function () use ($which, $row): bool {
                    if ($which->clone()->whereKey($row->id)->delete() !== 1) {
                        return false; // A message came in since.
                    }
                    DB::table('ai_customer_confirmations')->where('conversation_id', $row->id)->delete();
                    ConversationMessage::query()->where('conversation_id', $row->id)->delete();
                    LaravelConversation::query()->whereKey($row->id)->delete();
                    // In no chat any more: ai-assistant:prune deletes them from the disk.
                    Attachment::query()->where('conversation_id', $row->id)->update(['conversation_id' => null]);

                    return true;
                });
            }
        });

        return $deleted;
    }

    /** @return list<int> who has something here, and has no account any more or one without personal data */
    private function gonePeople(): array
    {
        $user = new (app(Panel::class)->getUserModel());
        $gone = [];
        foreach (['ai_customer_conversations', 'ai_customer_requests', 'ai_customer_confirmations'] as $table) {
            $people = DB::table($table)->whereNotNull('user_id')->where(function (Query $query) use ($table, $user): void {
                $query->whereNotExists(fn (Query $users) => $users->from($user->getTable())->whereColumn($user->getQualifiedKeyName(), "{$table}.user_id"));
                if (Schema::hasColumn('account_profiles', 'anonymized_at')) {
                    $query->orWhereExists(fn (Query $profiles) => $profiles->from('account_profiles')->whereColumn('account_profiles.user_id', "{$table}.user_id")->whereNotNull('anonymized_at'));
                }
            })->distinct()->pluck('user_id');
            $gone = [...$gone, ...$people->map(fn (mixed $id): int => (int) $id)->all()];
        }

        return array_values(array_unique($gone));
    }

    /** Notes since when a person can't open a conversation any more, and forgets it when they can again. */
    private function markUnreachable(): void
    {
        if (! Schema::hasTable('saas_workspaces')) {
            return;
        }
        Conversation::query()->chunkById(500, function (Collection $conversations): void {
            $owners = DB::table('saas_workspaces')->whereIn('id', $conversations->pluck('workspace_id')->unique())->pluck('owner_id', 'id');
            $roles = DB::table('saas_members')->whereIn('workspace_id', $owners->keys())->whereIn('user_id', $conversations->pluck('user_id')->unique())
                ->get(['workspace_id', 'user_id', 'role'])->mapWithKeys(fn (object $row): array => ["{$row->workspace_id}:{$row->user_id}" => $row->role]);
            $change = ['lost' => [], 'back' => []];
            foreach ($conversations as $conversation) {
                // Not Workspace::roleOf(): someone who is locked out, or has yet to verify a new address, keeps their text.
                $role = (int) ($owners[$conversation->workspace_id] ?? 0) === $conversation->user_id ? Role::Owner
                    : Role::tryFrom((string) ($roles["{$conversation->workspace_id}:{$conversation->user_id}"] ?? ''));
                $reaches = $role !== null && self::reachesThings($conversation, $role);
                if ($reaches !== ($conversation->unreachable_since === null)) {
                    $change[$reaches ? 'back' : 'lost'][] = $conversation->id;
                }
            }
            // Past the model: updated_at is the last message.
            Conversation::query()->toBase()->whereIn('id', $change['lost'])->update(['unreachable_since' => now()]);
            Conversation::query()->toBase()->whereIn('id', $change['back'])->update(['unreachable_since' => null]);
        });
    }

    private static function reachesThings(Conversation $conversation, Role $role): bool
    {
        return array_all($conversation->things ?? [], function (array $ids, string $type) use ($conversation, $role): bool {
            $entity = Saas::entities()[$type] ?? null;

            return $entity !== null && in_array($role, $entity->roles(EntityAbility::View), true)
                && $entity->existing([$conversation->workspace_id])->whereKey($ids)->count() === count($ids);
        });
    }

    /** Kept for invoices, and then deleted too. */
    private function deleteNumbers(): void
    {
        $months = config('ai-assistant.customers.keep_numbers_months');
        if (! is_numeric($months) || (int) $months < 1) {
            return;
        }
        $before = now()->startOfMonth()->subMonths((int) $months);
        DB::table('ai_customer_usage')->where('month', '<', $before->format('Y-m'))->delete();
        while (DB::table('ai_customer_requests')->where('month', '<', $before->format('Y-m'))->limit(1000)->delete() > 0) {
        }
    }

    private static function workspaceOf(string $table): Query
    {
        return DB::table('saas_workspaces')->whereColumn('saas_workspaces.id', "{$table}.workspace_id");
    }
}
