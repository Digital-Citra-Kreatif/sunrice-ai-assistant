<?php

declare(strict_types=1);

use Laravel\Ai\Models\Conversation;
use Sunrice\AiAssistant\Agent\ModelChain;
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
        ->and($log->model)->toBe('meta/muse-ember-1.1:free')
        ->and($log->requested_model)->toBe('general')
        ->and($log->fallback_index)->toBe(0)
        ->and($log->conversation_id)->not->toBeNull()
        ->and($log->latency_ms)->toBeInt();
});

it('returns the admin\'s usage with the chat list, so the sidebar updates after each reply', function () {
    $user = superAdmin();
    AssistantRequest::query()->create(['user_id' => $user->id, 'status' => AssistantRequest::OK, 'tokens_in' => 1200, 'tokens_out' => 300]);

    $this->getJson('/admin/ai-assistant/conversations')->assertOk()
        ->assertJsonPath('usage.today.tokens', 1500)
        ->assertJsonPath('usage.today.requests', 1)
        ->assertJsonPath('usage.limits.per_minute', 10)
        ->assertJsonMissingPath('usage.today.cost')
        ->assertJsonMissingPath('usage.limits.user_daily_cost');
});

it('ships one tier in plain config, with its fallbacks', function () {
    $config = require dirname(__DIR__, 2).'/config/ai-assistant.php';

    expect($config['default'])->toBe('general')
        ->and(array_keys($config['tiers']))->toBe(['general'])
        ->and($config['tiers']['general'])->toMatchArray(['label' => 'General', 'provider' => 'openrouter', 'model' => 'meta/muse-ember-1.1:free'])
        ->and($config['tiers']['general']['fallbacks'])->toBe([
            ['provider' => 'openrouter', 'model' => 'openai/gpt-6.2-sol'],
            ['provider' => 'openrouter', 'model' => 'google/gemini-4-hydrogen'],
        ])
        ->and($config['providers']['meta'])->toMatchArray(['driver' => 'openai-compatible', 'url' => 'https://api.meta.ai/v1'])
        ->and($config['guard']['topic_model'])->toBe(['provider' => 'openrouter', 'model' => 'meta/muse-ember-1.1:free'])
        ->and($config)->not->toHaveKey('pricing')
        ->and($config['limits'])->not->toHaveKeys(['user_daily_cost', 'monthly_cost']);
});

it('offers tier labels only, never the models behind them', function () {
    config(['ai-assistant.tiers' => [
        'fast' => ['label' => 'Fast', 'provider' => 'openrouter', 'model' => 'meta/muse-ember-1.1:free', 'fallbacks' => []],
        'smart' => ['label' => 'Smart', 'provider' => 'openrouter', 'model' => 'anthropic/claude-opus-5.5', 'fallbacks' => [['provider' => 'meta', 'model' => 'muse-ember-1.1']]],
    ], 'ai-assistant.default' => 'smart']);
    admin('ai-assistant.use');

    $this->get('/admin/ai-assistant')->assertOk()->assertInertia(fn ($page) => $page
        ->where('tiers', [['key' => 'fast', 'label' => 'Fast', 'available' => true], ['key' => 'smart', 'label' => 'Smart', 'available' => true]])
        ->where('defaultTier', 'smart')
        ->where('showToolCalls', false)
        ->missing('models'));
    config(['ai-assistant.tools.show_calls' => true]);
    $this->get('/admin/ai-assistant')->assertOk()->assertInertia(fn ($page) => $page->where('showToolCalls', true));
    // Meta has no key here, so the chain skips it.
    expect(app(ModelChain::class)->chain('smart'))->toBe([['provider' => 'openrouter', 'model' => 'anthropic/claude-opus-5.5']]);
});

it('can mix providers in a tier: Meta direct first, OpenRouter after', function () {
    config(['ai-assistant.providers.meta.key' => 'meta-test-key', 'ai-assistant.tiers' => [
        'general' => ['label' => 'General', 'provider' => 'meta', 'model' => 'muse-ember-1.1', 'fallbacks' => [['provider' => 'openrouter', 'model' => 'meta/muse-ember-1.1:free']]],
    ]]);
    $chain = app(ModelChain::class);

    $providers = $chain->register($chain->chain());

    expect($providers)->toBe(['ai-assistant-0' => 'muse-ember-1.1', 'ai-assistant-1' => 'meta/muse-ember-1.1:free'])
        ->and(config('ai.providers.ai-assistant-0'))->toMatchArray(['driver' => 'openai-compatible', 'url' => 'https://api.meta.ai/v1', 'key' => 'meta-test-key']);
});

it('gives a chat another name', function () {
    StoreAssistant::fake(['Twelve.']);
    superAdmin();
    $this->post('/admin/ai-assistant/chat', chatBody('How many sofas?'))->streamedContent();
    $url = '/admin/ai-assistant/conversations/'.Conversation::query()->sole()->id;

    $this->patchJson($url, ['title' => ''])->assertUnprocessable()->assertJsonValidationErrors(['title' => 'The Name field is required.']);
    $this->patchJson($url, ['title' => 'Stock'])->assertOk();

    $this->getJson('/admin/ai-assistant/conversations')->assertJsonPath('conversations.0.title', 'Stock');
});
