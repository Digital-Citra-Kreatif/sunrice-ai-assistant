<?php

declare(strict_types=1);

use Sunrice\AiAssistant\Agent\StoreAssistant;
use Sunrice\AiAssistant\Models\AssistantRequest;

it('streams a reply in the Vercel UI message stream protocol and logs the request', function () {
    StoreAssistant::fake(['Your store sold 12 orders today.']);
    $user = admin('ai-assistant.use');

    $response = $this->post('/admin/ai-assistant/chat', chatBody('How many orders today?'), ['User-Agent' => 'PestBrowser/1.0']);

    $response->assertOk();
    expect($response->headers->get('x-vercel-ai-ui-message-stream'))->toBe('v1');
    $body = $response->streamedContent();
    expect(streamedText($body))->toBe('Your store sold 12 orders today.')
        ->and($body)->toContain('"type":"start"')->toContain('"type":"finish"')->toContain('conversationId');

    $log = AssistantRequest::query()->sole();
    expect($log->status)->toBe('ok')
        ->and($log->user_id)->toBe($user->id)
        ->and($log->user_agent)->toBe('PestBrowser/1.0')
        ->and($log->ip_address)->toBe('127.0.0.1')
        ->and($log->prompt)->toBe('How many orders today?')
        ->and($log->response)->toBe('Your store sold 12 orders today.')
        ->and($log->provider)->toBe('openrouter')
        ->and($log->model)->toBe('anthropic/claude-sonnet-5.5')
        ->and($log->fallback_index)->toBe(0)
        ->and($log->conversation_id)->not->toBeNull()
        ->and($log->latency_ms)->toBeInt();
});

it('returns the admin\'s usage with the chat list, so the sidebar updates after each reply', function () {
    $user = superAdmin();
    AssistantRequest::query()->create(['user_id' => $user->id, 'status' => AssistantRequest::OK, 'tokens_in' => 1200, 'tokens_out' => 300, 'cost' => 0.25]);

    $this->getJson('/admin/ai-assistant/conversations')->assertOk()
        ->assertJsonPath('usage.today.tokens', 1500)
        ->assertJsonPath('usage.today.requests', 1)
        ->assertJsonPath('usage.limits.per_minute', 10);
});

it('reads the fallback list from AI_ASSISTANT_FALLBACKS', function (?string $value, array $expected) {
    $value === null ? putenv('AI_ASSISTANT_FALLBACKS') : putenv("AI_ASSISTANT_FALLBACKS={$value}");
    try {
        $config = require dirname(__DIR__, 2).'/config/ai-assistant.php';
        expect($config['fallbacks'])->toBe($expected);
    } finally {
        putenv('AI_ASSISTANT_FALLBACKS');
    }
})->with([
    'default' => [null, [['provider' => 'openrouter', 'model' => 'openai/gpt-6.2-sol'], ['provider' => 'openrouter', 'model' => 'google/gemini-4-hydrogen']]],
    'free model ids keep their suffix' => ['openrouter:meta/muse-ember-1.1:free, google/gemini-4-hydrogen', [['provider' => 'openrouter', 'model' => 'meta/muse-ember-1.1:free'], ['provider' => 'openrouter', 'model' => 'google/gemini-4-hydrogen']]],
    'other providers' => ['compatible:local-model', [['provider' => 'compatible', 'model' => 'local-model']]],
]);
