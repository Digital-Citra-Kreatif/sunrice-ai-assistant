<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Ai\Models\Conversation as LaravelConversation;
use Laravel\Ai\Models\ConversationMessage;
use Sunrice\Admin\Panel;
use Sunrice\Admin\Settings\SettingsStore;
use Sunrice\AiAssistant\Attachments\Attachment;
use Sunrice\Saas\Facades\Saas;
use Sunrice\Saas\Workspaces\EntityAbility;
use Sunrice\Saas\Workspaces\Role;

/**
 * What customers wrote, deleted when its time has come, by the daily
 * ai-assistant:prune. It runs in every mode: also in an app that is single
 * tenant again, or without sunrice/saas. A row that is missing never deletes
 * anything at once: it can be back tomorrow, and what is deleted can't.
 */
final class Cleanup
{
    /** How long the text of someone who lost the workspace waits, in case they get it back. */
    public const UNREACHABLE_DAYS = 30;

    /** @return int how many conversations were deleted */
    public function run(): int
    {
        $this->markUnreachable();
        $keep = $this->keepDays();
        $deleted = $keep === null ? 0 : $this->delete(Conversation::query()->where('updated_at', '<', now()->subDays($keep)));
        $deleted += $this->delete(Conversation::query()->where('unreachable_since', '<', now()->subDays(self::UNREACHABLE_DAYS)));
        foreach ($this->anonymized() as $person) {
            $deleted += $this->forget($person);
        }
        if (Schema::hasTable('saas_workspaces')) {
            // Of an owner before: the one of now has to agree, and if it goes back, so has the first. One whose workspace is missing stays, and is off.
            DB::table('ai_customer_workspaces')->whereExists(fn (Query $workspaces) => $workspaces->from('saas_workspaces')
                ->whereColumn('saas_workspaces.id', 'ai_customer_workspaces.workspace_id')->whereColumn('saas_workspaces.owner_id', '!=', 'ai_customer_workspaces.enabled_by'))->delete();
        }
        // They stay as long as their chat, which shows what came of them.
        DB::table('ai_customer_confirmations')->where('expires_at', '<', now()->subDay())
            ->whereNotExists(fn (Query $chats) => $chats->from('ai_customer_conversations')->whereColumn('ai_customer_conversations.id', 'ai_customer_confirmations.conversation_id'))->delete();
        app(CreditLedger::class)->expire();
        $this->deleteNumbers();

        return $deleted;
    }

    /**
     * How long staff keep conversations. Null, so all of them, when nothing
     * is saved: nobody turned the assistant on, or the settings are missing
     * for a moment, and the default would delete what staff chose to keep.
     */
    private function keepDays(): ?int
    {
        app(SettingsStore::class)->forget(); // What is remembered may be from that moment too.

        return DB::table(SettingsStore::TABLE)->where('key', CustomerSettings::key())->exists() ? app(CustomerSettings::class)->keepDays : null;
    }

    /** Text, cards and files of a person who is gone for certain. The numbers stay, without them. */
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

    /** @return list<int> who has something here, and a profile that says they were anonymized. No row at all is no proof of anything */
    private function anonymized(): array
    {
        if (! Schema::hasColumn('account_profiles', 'anonymized_at')) {
            return [];
        }
        $people = array_map(fn (string $table): Collection => DB::table($table)->whereNotNull('user_id')
            ->whereExists(fn (Query $profiles) => $profiles->from('account_profiles')->whereColumn('account_profiles.user_id', "{$table}.user_id")->whereNotNull('anonymized_at'))
            ->distinct()->pluck('user_id'), ['ai_customer_conversations', 'ai_customer_requests', 'ai_customer_confirmations']);

        return array_values(collect($people)->flatten()->map(fn (mixed $id): int => (int) $id)->unique()->all());
    }

    /**
     * Notes since when a person can't open a conversation any more, and
     * forgets it when they can again. A person or workspace whose row is
     * missing is no more than that: a restore or an import may be halfway.
     */
    private function markUnreachable(): void
    {
        $user = app(Panel::class)->getUserModel();
        $workspaces = Schema::hasTable('saas_workspaces') && Schema::hasTable('saas_members');
        Conversation::query()->chunkById(500, function (Collection $conversations) use ($user, $workspaces): void {
            // Without scopes: an account in the trash is there.
            $people = (new $user)->newQueryWithoutScopes()->whereKey($conversations->pluck('user_id')->unique()->all())->toBase()->pluck((new $user)->getKeyName())->flip();
            $owners = $workspaces ? DB::table('saas_workspaces')->whereIn('id', $conversations->pluck('workspace_id')->unique())->pluck('owner_id', 'id') : collect();
            $roles = $workspaces ? DB::table('saas_members')->whereIn('workspace_id', $owners->keys())->whereIn('user_id', $people->keys())
                ->get(['workspace_id', 'user_id', 'role'])->mapWithKeys(fn (object $row): array => ["{$row->workspace_id}:{$row->user_id}" => $row->role]) : collect();
            $change = ['lost' => [], 'back' => []];
            foreach ($conversations as $conversation) {
                // Not Workspace::roleOf(): someone who is locked out, or has yet to verify a new address, keeps their text.
                $role = (int) ($owners[$conversation->workspace_id] ?? 0) === $conversation->user_id ? 'owner' : $roles["{$conversation->workspace_id}:{$conversation->user_id}"] ?? null;
                $reaches = $people->has($conversation->user_id) && (! $workspaces || $role !== null)
                    && (! AiCustomers::exist() || self::reachesThings($conversation, Role::tryFrom((string) $role))); // In single tenant nobody knows the things.
                if ($reaches !== ($conversation->unreachable_since === null)) {
                    $change[$reaches ? 'back' : 'lost'][] = $conversation->id;
                }
            }
            // Past the model: updated_at is the last message.
            Conversation::query()->toBase()->whereIn('id', $change['lost'])->update(['unreachable_since' => now()]);
            Conversation::query()->toBase()->whereIn('id', $change['back'])->update(['unreachable_since' => null]);
        });
    }

    private static function reachesThings(Conversation $conversation, ?Role $role): bool
    {
        return $role !== null && array_all($conversation->things ?? [], function (array $ids, string $type) use ($conversation, $role): bool {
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
}
