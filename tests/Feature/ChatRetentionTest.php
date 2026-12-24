<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use Sunrice\AiAssistant\Agent\StoreAssistant;
use Sunrice\AiAssistant\Attachments\Attachment;
use Sunrice\AiAssistant\Models\AssistantRequest;

/** A chat with a file, last used this many days ago; returns its id. */
function oldChat(int $days, string ...$agents): string
{
    $id = (string) Str::uuid();
    $at = now()->subDays($days);
    Conversation::query()->forceCreate(['id' => $id, 'participant_type' => 'user', 'participant_id' => '1', 'title' => 'Stock', 'created_at' => $at, 'updated_at' => $at]);
    foreach ($agents ?: [StoreAssistant::class] as $agent) {
        ConversationMessage::query()->forceCreate(['id' => (string) Str::uuid(), 'conversation_id' => $id, 'participant_type' => 'user', 'participant_id' => '1', 'agent' => $agent, 'role' => 'user',
            'content' => 'Hi', 'attachments' => [], 'steps' => [], 'usage' => [], 'meta' => [], 'status' => 'completed', 'created_at' => $at, 'updated_at' => $at]);
    }
    Storage::disk('local')->put("{$id}.txt", 'Hi');
    Attachment::query()->forceCreate(['user_id' => '1', 'conversation_id' => $id, 'name' => 'a.txt', 'extension' => 'txt', 'mime' => 'text/plain', 'size' => 2, 'disk' => 'local', 'path' => "{$id}.txt", 'created_at' => $at]);

    return $id;
}

beforeEach(fn () => Storage::fake('local'));

it('keeps every chat and its files unless a retention is set', function (mixed $days) {
    config(['ai-assistant.chats.keep_days' => $days]);
    $chat = oldChat(3000);
    AssistantRequest::query()->create(['status' => 'ok', 'created_at' => now()->subDays(3000)]);

    // Also when the log is cleaned up on request.
    $this->artisan('ai-assistant:prune', ['--days' => 1])->assertSuccessful();

    expect(AssistantRequest::query()->count())->toBe(0)
        ->and(Conversation::query()->count())->toBe(1)->and(ConversationMessage::query()->count())->toBe(1)->and(Attachment::query()->count())->toBe(1);
    Storage::disk('local')->assertExists("{$chat}.txt");
})->with(['the default' => null, 'empty' => '', 'zero' => 0, 'words' => 'never', 'below zero' => -5]);

it('has no retention for chats by default', function () {
    expect(config()->has('ai-assistant.chats.keep_days'))->toBeTrue()->and(config('ai-assistant.chats.keep_days'))->toBeNull();
});

it('deletes chats without a recent message with their files, once a retention is set', function () {
    // The log has a period of its own.
    config(['ai-assistant.chats.keep_days' => '30', 'ai-assistant.log.keep_days' => null]);
    AssistantRequest::query()->create(['status' => 'ok', 'created_at' => now()->subDays(31)]);
    $old = oldChat(31);
    $recent = oldChat(29);
    // The app's own agents may keep their chats in the same tables.
    $others = oldChat(31, 'App\\Agents\\Helper');
    $shared = oldChat(31, StoreAssistant::class, 'App\\Agents\\Helper');

    $this->artisan('ai-assistant:prune')->assertSuccessful();

    $kept = [$recent, $others, $shared];
    expect(Conversation::query()->pluck('id')->all())->toEqualCanonicalizing($kept)
        ->and(ConversationMessage::query()->distinct()->pluck('conversation_id')->all())->toEqualCanonicalizing($kept)
        ->and(Attachment::query()->pluck('conversation_id')->all())->toEqualCanonicalizing($kept)
        ->and(AssistantRequest::query()->count())->toBe(1);
    Storage::disk('local')->assertMissing("{$old}.txt")->assertExists("{$recent}.txt");
});
