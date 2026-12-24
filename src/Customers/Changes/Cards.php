<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers\Changes;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as Query;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Sunrice\Admin\Panel;
use Sunrice\AiAssistant\Customers\Conversation;
use Sunrice\AiAssistant\Customers\Refused;
use Sunrice\AiAssistant\Customers\ScopedCall;
use Sunrice\AiAssistant\Tools\BridgeResult;
use Sunrice\Saas\Workspaces\Workspace;
use Throwable;

/**
 * The cards on which a person confirms what the assistant asked for. The
 * model can only have one written. What runs is what the card has, once, and
 * only when all that made it possible is still so.
 */
final readonly class Cards
{
    /** More than anyone reads before they confirm. */
    private const MAX_CHARS = 20000;

    public function __construct(private ScopedCall $calls) {}

    /**
     * Writes a card and runs nothing. One that still waits in this chat makes
     * place for it, so there is never a doubt about which one is meant.
     *
     * @param  array<string, mixed>  $arguments  as the model gave them
     *
     * @throws Refused
     */
    public function write(string $conversation, string $tool, array $arguments): Card|BridgeResult
    {
        if (strlen((string) json_encode($arguments, JSON_UNESCAPED_UNICODE)) > self::MAX_CHARS) {
            return BridgeResult::failed('This is too long. Do it in smaller parts.');
        }
        $change = $this->calls->describe($conversation, $tool, $arguments);
        if ($change instanceof BridgeResult) {
            return $change;
        }
        if ($change->isNothing()) {
            return BridgeResult::failed('It is like that already, so there is nothing to change.');
        }

        return DB::transaction(function () use ($conversation, $tool, $arguments, $change): Card|BridgeResult {
            $chat = Conversation::query()->lockForUpdate()->find($conversation); // Whoever deletes the chat locks it first too.
            if ($chat === null) {
                return BridgeResult::failed(__('Not found.'));
            }
            Card::query()->where('conversation_id', $chat->id)->where('status', Status::Waiting)->update(['status' => Status::Cancelled]);

            return Card::query()->create([
                'id' => Str::random(40), 'conversation_id' => $chat->id, 'user_id' => $chat->user_id, 'workspace_id' => $chat->workspace_id, 'things' => $chat->things,
                'tool' => $tool, 'arguments' => $arguments, 'fingerprint' => self::fingerprint($tool, $change), 'status' => Status::Waiting, 'expires_at' => now()->addMinutes(Card::MINUTES),
                'shown' => ['question' => $change->question, 'workspace' => Workspace::query()->findOrFail($chat->workspace_id)->name, 'record' => self::title($tool, $change), 'id' => $change->record?->getKey(), 'values' => $change->values],
            ]);
        });
    }

    /** Whoever asks for a card of somebody else hears what they would for one that never was. */
    public function find(?Authenticatable $user, string $id): ?Card
    {
        return $user === null ? null : Card::query()->where('user_id', $user->getAuthIdentifier())->find($id);
    }

    public function cancel(Card $card): Card
    {
        Card::query()->whereKey($card->id)->where('status', Status::Waiting)->update(['status' => Status::Cancelled]);

        return $card->refresh();
    }

    /**
     * Runs a card that waits. Of all presses only one gets it from waiting to
     * running, and that is saved before anything else: from there nothing
     * brings it back, so whatever happens it doesn't run twice.
     */
    public function confirm(Authenticatable&Model $user, Card $card): Card
    {
        $mine = Card::query()->whereKey($card->id)->where('user_id', $user->getKey())->where('status', Status::Waiting)->where('expires_at', '>', now())->update(['status' => Status::Running]);
        $card->refresh();
        if ($mine !== 1) {
            return $card;
        }
        $started = false;
        try {
            $this->run($user, $card, $started);
        } catch (NotDone $e) {
            self::end($card, $e->status, $e->getMessage());
        } catch (Throwable $e) {
            Log::error('A change that a customer confirmed was stopped: '.$e::class.' at '.basename($e->getFile()).':'.$e->getLine());
            // Once it has begun nobody can say what came of it, so the card stays as it is. It says "done" when it was saved after all.
            $started || self::end($card, Status::Refused, __('That did not work.'));
        }

        return $card->refresh();
    }

    /**
     * The change and "done" on the card are saved together or not at all. The
     * locks are those of sunrice/saas, in its order: people, workspace, record.
     * Nothing is read before them, or the database would show how it was.
     *
     * @throws NotDone
     */
    private function run(Authenticatable&Model $user, Card $card, bool &$started): void
    {
        $owner = Workspace::query()->whereKey($card->workspace_id)->value('owner_id');
        DB::transaction(function () use ($user, $card, $owner, &$started): void {
            $people = app(Panel::class)->getUserModel()::query();
            $people->whereKey(array_filter([$user->getKey(), $owner]))->orderBy($people->getModel()->getKeyName())->lockForUpdate()->get();
            $workspace = Workspace::query()->whereKey($card->workspace_id)->lockForUpdate()->first();
            // A tool that isn't offered any more, for whatever reason, runs nothing.
            $record = ScopedCall::modelOf($card->tool) ?? throw new NotDone(Status::Refused, __('That did not work.'));
            $card->shown['id'] === null || self::row($record, $card->shown['id'], lock: true);
            // From here on the database shows it as it is now, and all of it stays so.
            $chat = Conversation::query()->find($card->conversation_id);
            if ($chat === null || $chat->user_id !== $card->user_id || $chat->workspace_id !== $card->workspace_id || $chat->things !== $card->things || $workspace?->owner_id !== $owner) {
                throw new NotDone(Status::Refused, __('This chat can no longer be used. Start a new one.'));
            }
            try {
                $change = $this->calls->describe($chat->id, $card->tool, $card->arguments);
                $change instanceof Change || throw new NotDone(Status::Refused, (string) $change->error);
                self::fingerprint($card->tool, $change) === $card->fingerprint || throw new NotDone(Status::Changed);
                $started = true;
                $answer = $this->calls->run($chat->id, $card->tool, $card->arguments, confirmed: true);
            } catch (Refused $e) {
                throw new NotDone(Status::Refused, $e->why->message());
            }
            $answer->ok || throw new NotDone(Status::Refused, (string) $answer->error);
            // Gone with its chat meanwhile: then the change is undone too.
            Card::query()->whereKey($card->id)->where('status', Status::Running)->update(['status' => Status::Done]) === 1 || throw new RuntimeException('The card is gone.');
        });
    }

    private static function end(Card $card, Status $status, string $said = ''): void
    {
        Card::query()->whereKey($card->id)->where('status', Status::Running)->update(['status' => $status, 'said' => $said === '' ? null : Str::limit($said, 400, '…')]);
    }

    /** @return array<mixed> all columns, as the database has them */
    private static function row(Model $record, mixed $id, bool $lock = false): array
    {
        return (array) $record->newQueryWithoutScopes()->toBase()->where($record->getKeyName(), $id)->when($lock, fn (Query $query) => $query->lockForUpdate())->first();
    }

    /**
     * The whole record, and what the card says of it. The record was read a
     * moment before its row is, so what the tool had of it goes over that:
     * then a card about something older never fits the row it is compared with.
     */
    private static function fingerprint(string $tool, Change $change): string
    {
        $record = $change->record;

        return hash('sha256', serialize([$record === null ? null : [$record::class, [...self::row($record, $record->getKey()), ...$record->getRawOriginal()]], $change->question, self::title($tool, $change), array_map(fn (array $value): array => [$value['old'], $value['new']], $change->values)]));
    }

    private static function title(string $tool, Change $change): ?string
    {
        return $change->record === null ? null : ScopedCall::tools()[$tool]::resource()::title($change->record);
    }
}
