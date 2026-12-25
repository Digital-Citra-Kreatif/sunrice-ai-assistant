<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers\Chat;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Models\Conversation as LaravelConversation;
use Laravel\Ai\Models\ConversationMessage;
use Sunrice\Admin\Users\Impersonation;
use Sunrice\AiAssistant\Customers\AiCustomers;
use Sunrice\AiAssistant\Customers\Changes\Card;
use Sunrice\AiAssistant\Customers\Conversation;
use Sunrice\AiAssistant\Customers\CustomerSettings;
use Sunrice\AiAssistant\Customers\EightQuestions;
use Sunrice\AiAssistant\Guard\Redactor;
use Sunrice\Saas\Facades\Saas;
use Sunrice\Saas\Workspaces\Workspace;

/** The chats of a customer: only their own, and only while they still reach all that a chat is about. */
final readonly class Chats
{
    private const LISTED = 100;

    private const SHOWN = 200;

    public function __construct(private EightQuestions $questions) {}

    /** Whether the menu has it: for who can use it, can turn it on, or has something to read. */
    public function concern(Authenticatable $user): bool
    {
        $mine = Workspace::query()->accessibleTo($user);
        if (Conversation::query()->where('user_id', $user->getAuthIdentifier())->whereIn('workspace_id', $mine->clone()->select('id'))->exists()) {
            return true;
        }

        // The plan is the owner's, so each of them is asked once.
        return CustomerSettings::isOn() && $mine->whereNull('inactive_reason')->where(fn (Builder $either) => $either->where('owner_id', $user->getAuthIdentifier())
            ->orWhereIn('id', DB::table('ai_customer_workspaces')->select('workspace_id')->where('others', true)->whereColumn('enabled_by', 'saas_workspaces.owner_id')))
            ->with('owner')->get()->unique('owner_id')->contains(fn (Workspace $workspace): bool => Saas::for($workspace->owner)->allows(AiCustomers::FEATURE));
    }

    /** To read. Null for anyone else's, as for one that never was. */
    public function find(?Authenticatable $user, string $id): ?Conversation
    {
        $chat = Conversation::query()->find($id);

        return $chat !== null && $this->questions->mayRead($user, $chat) ? $chat : null;
    }

    /** @return list<array{id: string, title: string, workspace: string, at: string|null}> the newest first */
    public function of(Authenticatable $user): array
    {
        if (app(Impersonation::class)->active()) {
            return [];
        }
        $workspaces = Workspace::query()->accessibleTo($user)->pluck('name', 'id');
        $chats = Conversation::query()->where('user_id', $user->getAuthIdentifier())->whereIn('workspace_id', $workspaces->keys())
            ->whereIn('id', ConversationMessage::query()->select('conversation_id'))
            ->orderByDesc('updated_at')->orderByDesc('id')->limit(self::LISTED)->get();
        $titles = LaravelConversation::query()->findMany($chats->pluck('id'))->pluck('title', 'id');
        $reach = []; // Many are about the same.

        return array_values($chats
            ->filter(function (Conversation $chat) use ($user, &$reach): bool {
                // Of the whole workspace, which they reach: that is all mayRead() would ask.
                return $chat->things === null || ($reach["{$chat->workspace_id} ".json_encode($chat->things)] ??= $this->questions->mayRead($user, $chat));
            })
            ->map(fn (Conversation $chat): array => ['id' => $chat->id, 'title' => (string) ($titles[$chat->id] ?? ''), 'workspace' => $workspaces[$chat->workspace_id], 'at' => $chat->updated_at?->toIso8601String()])
            ->all());
    }

    /** @return list<array{id: string, role: 'user'|'assistant', text: string, cards: list<Card>, ended: string|null}> the last ones, the oldest first, each with the changes it asked for */
    public static function messages(string $id, int $limit = self::SHOWN): array
    {
        $messages = ConversationMessage::query()->where('conversation_id', $id)->orderByDesc('id')->limit($limit)->get(['id', 'role', 'content', 'steps', 'meta', 'status'])->reverse();
        $cards = Card::query()->where('conversation_id', $id)->where(fn (Builder $of) => $of->whereNull('message_id')->orWhereIn('message_id', $messages->pluck('id')))->orderBy('created_at')->get()->groupBy('message_id');
        $messages = $messages->toBase()->map(fn (ConversationMessage $message): array => [
            'id' => (string) $message->getKey(),
            'role' => $message->getAttribute('role') === 'user' ? 'user' : 'assistant',
            'text' => $message->getAttribute('role') === 'user' ? (string) $message->getAttribute('content') : self::answer($message),
            'cards' => array_values($cards->pull((string) $message->getKey())?->all() ?? []),
            'ended' => $message->getAttribute('meta')['ended'] ?? ($message->status === MessageStatus::Failed ? 'error' : null),
        ])
            ->filter(fn (array $message): bool => trim($message['text']) !== '' || $message['cards'] !== []);
        $found = array_values($messages->all());
        foreach ($cards as $alone) { // Its answer is still being written, or was lost.
            $found[] = ['id' => 'card', 'role' => 'assistant', 'text' => '', 'cards' => array_values($alone->all()), 'ended' => null];
        }

        return $found;
    }

    /**
     * After an answer: its chat gets a title, its card a place, and how it `$ended` is kept with it. When the chat was deleted while
     * it was being written, what laravel/ai has just kept goes too.
     */
    public static function keep(string $id, string $text, ?string $answer = null, ?string $ended = null): void
    {
        DB::transaction(function () use ($id, $text, $answer, $ended): void {
            $chat = Conversation::query()->lockForUpdate()->find($id); // Cleanup deletes this row first.
            if ($chat === null) {
                ConversationMessage::query()->where('conversation_id', $id)->delete();
                LaravelConversation::query()->whereKey($id)->delete();
            } elseif (ConversationMessage::query()->where('conversation_id', $id)->exists()) {
                LaravelConversation::query()->firstOrCreate(['id' => $id], [
                    'participant_type' => Customer::class, 'participant_id' => $chat->user_id, 'title' => Str::limit(Str::squish($text), 60, '…', preserveWords: true),
                ]);
                Card::query()->where('conversation_id', $id)->whereNull('message_id')
                    ->update(['message_id' => ConversationMessage::query()->where('conversation_id', $id)->where('role', 'assistant')->max('id')]);
                $answer === null || $ended === null || ConversationMessage::query()->whereKey($answer)->update(['meta->ended' => $ended]);
            }
        }, 3);
    }

    /** As it was read while it was written: without what the model said to itself before it called a tool, unless there is nothing else. */
    private static function answer(ConversationMessage $message): string
    {
        $last = $answer = '';
        foreach ((array) $message->getAttribute('steps') as $step) {
            $text = is_string($step['content'] ?? null) ? $step['content'] : '';
            $last = trim($text) === '' ? $last : $text;
            $answer .= ($step['tool_calls'] ?? []) === [] ? $text : '';
        }

        return Redactor::text(trim($answer) === '' ? $last : $answer);
    }
}
