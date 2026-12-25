<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Agent;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Storage\DatabaseConversationStore;

/**
 * laravel/ai keeps a question together with its answer, so without an
 * answer there is neither. This store keeps it before the answer starts,
 * and gives the agent what was said before it.
 */
final class KeptQuestion extends DatabaseConversationStore
{
    private ?string $id = null;

    /** @var Collection<int, Message> */
    private Collection $before;

    /** @return string the conversation, a new one when there was none */
    public static function keep(?string $conversation, Authenticatable $user, UserMessage $question): string
    {
        $store = new self(config('ai.conversations.connection'));
        [$type, $key] = [Conversation::participantType($user), Conversation::participantKey($user)];
        $conversation ??= $store->storeConversation($type, $key, Str::limit((string) $question->content, 50, preserveWords: true));
        $store->before = $store->getLatestConversationMessages($conversation, StoreAssistant::HISTORY);
        $store->id = $store->storeUserMessage($conversation, $type, $key, StoreAssistant::class, $question);
        app()->instance(ConversationStore::class, $store);

        return $conversation;
    }

    public function storeUserMessage(string $conversationId, ?string $participantType, string|int|null $participantId, string $agent, UserMessage $message): string
    {
        return $this->id ?? parent::storeUserMessage($conversationId, $participantType, $participantId, $agent, $message);
    }

    public function getLatestConversationMessages(string $conversationId, int $limit): Collection
    {
        return $this->id !== null ? $this->before : parent::getLatestConversationMessages($conversationId, $limit);
    }
}
