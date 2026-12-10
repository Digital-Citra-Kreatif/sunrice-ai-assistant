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
