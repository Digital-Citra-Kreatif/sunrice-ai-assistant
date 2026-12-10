<?php

declare(strict_types=1);

use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\TextResponse;
use Sunrice\AiAssistant\Agent\StoreAssistant;
use Sunrice\AiAssistant\Models\AssistantChange;
use Sunrice\AiAssistant\Models\AssistantRequest;

it('logs tokens and the estimated cost', function () {
    config(['ai-assistant.pricing' => ['anthropic/claude-sonnet-5.5' => [2.00, 10.00]]]);
    StoreAssistant::fake([new TextResponse('Hello', new TextUsage(1000, 500), new Meta)]);
    admin('ai-assistant.use');

    $this->post('/admin/ai-assistant/chat', chatBody('Hi'))->streamedContent();

    $log = AssistantRequest::query()->sole();
    expect($log->tokens_in)->toBe(1000)->and($log->tokens_out)->toBe(500)->and((float) $log->cost)->toBe(0.007);
});

it('fails over to the next model and logs which one served', function () {
    StoreAssistant::fake(function (string $prompt, $attachments, $provider) {
        if ($provider->name() === 'ai-assistant-0') {
            throw RateLimitedException::forProvider('openrouter');
        }

        return 'Served by the fallback.';
    });
    admin('ai-assistant.use');

    $body = $this->post('/admin/ai-assistant/chat', chatBody('Hi'))->streamedContent();

    expect(streamedText($body))->toBe('Served by the fallback.');
    $log = AssistantRequest::query()->sole();
    expect($log->status)->toBe('ok')->and($log->fallback_index)->toBe(1)->and($log->model)->toBe('openai/gpt-6.2-sol')
        ->and($log->error)->toContain('Failed over')->and($log->requested_model)->toBe('openrouter:anthropic/claude-sonnet-5.5');
});

it('uses the model the admin picked, and only one the picker offers', function () {
    StoreAssistant::fake(['a', 'b']);
    admin('ai-assistant.use');

    $this->post('/admin/ai-assistant/chat', chatBody('Hi', ['model' => 'openrouter:anthropic/claude-haiku-5.5']))->streamedContent();
    $this->post('/admin/ai-assistant/chat', chatBody('Hi', ['model' => 'openrouter:some/expensive-model']))->streamedContent();

    expect(AssistantRequest::query()->orderBy('id')->pluck('model')->all())->toBe(['anthropic/claude-haiku-5.5', 'anthropic/claude-sonnet-5.5']);
});

it('logs a failed request with its error', function () {
    config(['ai-assistant.fallbacks' => []]);
    StoreAssistant::fake(fn () => throw RateLimitedException::forProvider('openrouter'));
    admin('ai-assistant.use');

    $body = $this->post('/admin/ai-assistant/chat', chatBody('Hi'))->streamedContent();

    expect($body)->toContain('rate limiting');
    $log = AssistantRequest::query()->sole();
    expect($log->status)->toBe('error')->and($log->error)->toContain('RateLimitedException');
});

it('runs tools in a chat, logs the calls, and streams the change card', function () {
    superAdmin();
    $product = product('Rak Buku');
    StoreAssistant::fake([
        new ToolCall('call_1', 'update_product', ['id' => $product->entry_id, 'title' => 'Rak Buku Jati', 'publish' => true]),
        'I renamed it to Rak Buku Jati.',
    ]);

    $body = $this->post('/admin/ai-assistant/chat', chatBody('Rename Rak Buku to Rak Buku Jati'))->streamedContent();

    expect($body)->toContain('"type":"tool-input-available"')->toContain('"type":"tool-output-available"')->toContain('change_id')
        ->and(streamedText($body))->toBe('I renamed it to Rak Buku Jati.');
    $log = AssistantRequest::query()->sole();
    expect($log->tool_calls)->toHaveCount(1)->and($log->tool_calls[0]['name'])->toBe('update_product')->and($log->tool_calls[0]['ok'])->toBeTrue();
    $change = AssistantChange::query()->sole();
    expect($change->request_id)->toBe($log->id)->and($change->conversation_id)->toBe($log->conversation_id);

    // The conversation brings the card back with its state.
    $this->getJson("/admin/ai-assistant/conversations/{$log->conversation_id}")->assertOk()
        ->assertJsonPath("changes.{$change->id}.label", 'Product “Rak Buku Jati”')->assertJsonPath("changes.{$change->id}.reverted", false);
});

it('shows the log and one request\'s details to those who may see them', function () {
    StoreAssistant::fake(['Hello there']);
    admin('ai-assistant.use', 'ai-assistant.logs.view');
    $this->post('/admin/ai-assistant/chat', chatBody('Hi'))->streamedContent();
    $id = AssistantRequest::query()->sole()->id;

    $this->get('/admin/ai-assistant/logs?status=ok')->assertOk()->assertInertia(fn ($page) => $page->has('requests.data', 1)->where('requests.data.0.prompt', 'Hi'));
    $this->getJson("/admin/ai-assistant/logs/{$id}")->assertOk()->assertJsonPath('response', 'Hello there')->assertJsonPath('user_agent', 'Symfony');
});

it('prunes log entries older than the retention period', function () {
    config(['ai-assistant.log.keep_days' => 30]);
    AssistantRequest::query()->create(['status' => 'ok', 'created_at' => now()->subDays(31)]);
    AssistantRequest::query()->create(['status' => 'ok', 'created_at' => now()->subDays(29)]);

    $this->artisan('ai-assistant:prune')->assertSuccessful();

    expect(AssistantRequest::query()->count())->toBe(1);
});
