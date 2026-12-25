<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Agent {
    /** The browser goes away after this many looks at the connection; null: it stays. */
    function connection_aborted(): int
    {
        return ($GLOBALS['looksUntilGone'] ?? null) !== null && --$GLOBALS['looksUntilGone'] < 0 ? 1 : 0;
    }
}

namespace {
    use Illuminate\Http\Client\Factory;
    use Illuminate\Http\UploadedFile;
    use Illuminate\Support\Facades\Http;
    use Illuminate\Support\Facades\Storage;
    use Laravel\Ai\Models\Conversation;
    use Laravel\Ai\Models\ConversationMessage;
    use Sunrice\AiAssistant\Attachments\Attachment;
    use Sunrice\AiAssistant\Models\AssistantChange;
    use Sunrice\AiAssistant\Models\AssistantRequest;

    beforeEach(function () {
        config(['ai-assistant.tiers.general.fallbacks' => []]);
        $GLOBALS['looksUntilGone'] = null;
    });
    afterEach(fn () => $GLOBALS['looksUntilGone'] = null);

    /** What a provider streams: words, a tool call or an error, each step with its use. */
    function step(array $deltas, string $finish = 'stop', bool $ends = true): string
    {
        $chunks = array_map(fn (array $delta): array => isset($delta['error']) ? $delta : ['id' => 'g', 'model' => 'fake', 'choices' => [['index' => 0, 'delta' => $delta, 'finish_reason' => null]]], $deltas);
        if ($ends) {
            $chunks[] = ['id' => 'g', 'model' => 'fake', 'choices' => [['index' => 0, 'delta' => (object) [], 'finish_reason' => $finish]]];
            $chunks[] = ['id' => 'g', 'model' => 'fake', 'choices' => [], 'usage' => ['prompt_tokens' => 1000, 'completion_tokens' => 50, 'total_tokens' => 1050]];
        }

        return implode('', array_map(fn (array $chunk): string => 'data: '.json_encode($chunk)."\n\n", $chunks))."data: [DONE]\n\n";
    }

    function calls(string $tool, array $arguments): string
    {
        return step([['tool_calls' => [['index' => 0, 'id' => 'call_'.$tool, 'type' => 'function', 'function' => ['name' => $tool, 'arguments' => json_encode($arguments)]]]]], 'tool_calls');
    }

    /** The provider answers with these steps in turn. */
    function provider(string ...$steps): void
    {
        $sequence = Http::sequence();
        foreach ($steps as $step) {
            $sequence->push($step, 200, ['Content-Type' => 'text/event-stream']);
        }
        Http::fake(['*' => $sequence]);
    }

    /** Asks, and returns the parts that came. */
    function hear(string $question, array $extra = []): array
    {
        $body = test()->post('/admin/ai-assistant/chat', chatBody($question, $extra))->assertOk()->streamedContent();

        return array_values(array_filter(array_map(fn (string $frame) => json_decode(substr(trim($frame), 6), true), explode("\n\n", $body))));
    }

    /** The chat as it is after a reload. */
    function reopened(): array
    {
        return test()->getJson('/admin/ai-assistant/conversations/'.Conversation::query()->sole()->id)->assertOk()->json();
    }

    function textsOf(array $chat): array
    {
        return array_map(fn (array $message): array => [$message['role'], implode('', array_column(array_filter($message['parts'], fn (array $part): bool => $part['type'] === 'text'), 'text')), $message['metadata']['ended'] ?? null], $chat['messages']);
    }

    it('keeps a new chat, its question and its file when the first answer breaks at once', function () {
        Storage::fake('local');
        superAdmin();
        $file = $this->post('/admin/ai-assistant/attachments', ['file' => UploadedFile::fake()->createWithContent('stock.txt', 'Sofa: 3')], ['Accept' => 'application/json'])->assertCreated()->json();
        Http::fake(['*' => Http::response(['error' => ['message' => 'down']], 500)]);

        $parts = hear('', ['messages' => [['id' => 'q', 'role' => 'user', 'parts' => [['type' => 'text', 'text' => 'What is in it?'], ['type' => 'file', 'mediaType' => 'text/plain', 'url' => $file['url']]]]]]);

        $chat = reopened();
        expect($parts[0]['messageMetadata']['conversationId'])->toBe($chat['id'])->and(end($parts)['type'])->toBe('error')
            ->and(textsOf($chat))->toBe([['user', 'What is in it?', null]])
            ->and(Attachment::query()->sole()->conversation_id)->toBe($chat['id'])
            ->and(AssistantRequest::query()->sole()->status)->toBe('error');

        // And it goes on: the model hears the first question too, once.
        Http::swap(new Factory);
        provider(step([['content' => 'Three sofas.']]));
        hear('Well?', ['conversation_id' => $chat['id']]);
        expect(array_column(reopened()['messages'], 'role'))->toBe(['user', 'user', 'assistant'])
            ->and(array_column(array_filter(Http::recorded()[0][0]->data()['messages'], fn (array $m): bool => $m['role'] === 'user'), 'content'))->toHaveCount(2);
    });

    it('keeps the words, tokens and changes of an answer that breaks halfway', function (string $last, string $text) {
        superAdmin();
        $product = product('Rak Buku');
        provider(calls('find_tools', ['groups' => ['content']]), calls('cms_save_entry', ['id' => $product->entry_id, 'title' => 'Rak Jati']), $last);

        $parts = hear('Rename it');

        $change = AssistantChange::query()->sole();
        $log = AssistantRequest::query()->sole();
        $chat = reopened();
        expect(array_count_values(array_column($parts, 'type'))['error'])->toBe(1)
            ->and($log->status)->toBe('error')->and($log->error)->not->toBeNull()->and($log->tokens_in)->toBeGreaterThanOrEqual(2000)->and($log->tokens_out)->toBeGreaterThanOrEqual(100)
            ->and(textsOf($chat))->toBe([['user', 'Rename it', null], ['assistant', $text, 'error']])
            ->and(implode('', array_column($parts, 'delta')))->toBe($text)
            ->and(json_encode($chat['messages'][1]))->toContain('change_id')
            ->and($chat['changes'][$change->id]['after']['undoable'])->toBeTrue();
    })->with([
        'before a word' => [fn () => step([['error' => ['code' => 502, 'message' => 'broke']]], ends: false), ''],
        'after some words' => [fn () => step([['content' => 'I renamed '], ['content' => 'it to'], ['error' => ['code' => 502, 'message' => 'broke']]], ends: false), 'I renamed it to'],
    ]);

    it('ends in order when the browser goes away: no next step, and all that was done stays', function () {
        superAdmin();
        $product = product('Rak Buku');
        $GLOBALS['looksUntilGone'] = 1000;
        Http::fake(['*' => function () use ($product) {
            static $step = 0;
            if (++$step === 3) {
                $GLOBALS['looksUntilGone'] = 4; // Stop, a few words into the answer.
            }

            return Http::response(match ($step) {
                1 => calls('find_tools', ['groups' => ['content']]),
                2 => calls('cms_save_entry', ['id' => $product->entry_id, 'title' => 'Rak Jati']),
                default => step(array_map(fn (int $i): array => ['content' => "word{$i} "], range(1, 50))),
            }, 200, ['Content-Type' => 'text/event-stream']);
        }]);

        hear('Rename it');

        $log = AssistantRequest::query()->sole();
        $chat = reopened();
        [, [, $text, $ended]] = textsOf($chat);
        expect($log->status)->toBe('stopped')->and($log->tokens_in)->toBeGreaterThan(2000)->and($log->tokens_out)->toBeGreaterThan(100)->and($log->latency_ms)->not->toBeNull()
            ->and($text)->toStartWith('word1 ')->not->toContain('word9 ')->and($ended)->toBe('stopped')
            ->and($chat['changes'])->toHaveCount(1)->and(json_encode($chat['messages'][1]))->toContain('change_id');
    });

    it('runs no tool that a step asked for after the browser went away', function () {
        superAdmin();
        $product = product('Rak Buku');
        Http::fake(['*' => function () use ($product) {
            $GLOBALS['looksUntilGone'] = 0;

            return Http::response(calls('cms_save_entry', ['id' => $product->entry_id, 'title' => 'Rak Jati']), 200, ['Content-Type' => 'text/event-stream']);
        }]);

        hear('Rename it');

        Http::assertSentCount(1);
        expect(AssistantChange::query()->count())->toBe(0)->and($product->refresh()->title)->toBe('Rak Buku')
            ->and(AssistantRequest::query()->sole())->status->toBe('stopped')->tokens_in->toBeGreaterThan(0)
            ->and(textsOf(reopened()))->toBe([['user', 'Rename it', null], ['assistant', '', 'stopped']]);
    });

    it('says that an answer was cut off, also after a reload', function () {
        superAdmin();
        provider(step([['content' => 'You have three sofas and the first of th']], 'length'));

        $parts = hear('Which sofas?');

        expect(collect($parts)->firstWhere('type', 'finish')['messageMetadata']['ended'])->toBe('length')
            ->and(textsOf(reopened())[1])->toBe(['assistant', 'You have three sofas and the first of th', 'length'])
            ->and(AssistantRequest::query()->sole())->status->toBe('ok')->tokens_in->toBe(1000)->tokens_out->toBe(50);
    });

    it('draws the changes that no message holds, where they were made', function () {
        $user = superAdmin();
        provider(step([['content' => 'Hello.']]), step([['content' => 'Fine.']]));
        hear('Hi');
        $chat = Conversation::query()->sole()->id;
        $this->travel(1)->minutes();
        useTool('cms_save_entry', ['id' => product('Rak Buku')->entry_id, 'title' => 'Rak Jati']);
        $change = AssistantChange::query()->sole();
        $change->update(['conversation_id' => $chat]);
        $this->travel(1)->minutes();
        hear('How are you?', ['conversation_id' => $chat]);

        $messages = reopened()['messages'];
        expect(array_column($messages, 'role'))->toBe(['user', 'assistant', 'assistant', 'user', 'assistant'])
            ->and($messages[2]['parts'][0]['output']['change'])->toMatchArray(['id' => $change->id, 'reverted' => false]);

        // One that a message holds, but that was never linked to its chat, shows how it is now.
        $change->update(['conversation_id' => null, 'reverted_at' => now()]);
        ConversationMessage::query()->where('role', 'assistant')->orderBy('id')->first()
            ->update(['steps' => [['content' => '', 'tool_calls' => [['id' => 'c', 'name' => 'cms_save_entry', 'arguments' => [], 'result' => json_encode(['change' => $change->card()])]]]]]);
        $chat = reopened();
        expect($chat['messages'])->toHaveCount(4)->and($chat['changes'][$change->id]['reverted'])->toBeTrue();

        $change->update(['user_id' => $user->id + 1]);
        expect(reopened()['changes'])->toBe([]);
    });
}
