<?php

declare(strict_types=1);

use Sunrice\AiAssistant\Agent\StoreAssistant;
use Sunrice\AiAssistant\Models\AssistantRequest;

function logged(array $attributes): AssistantRequest
{
    return AssistantRequest::query()->create(['status' => 'ok', 'tokens_in' => 0, 'tokens_out' => 0, 'cost' => 0, ...$attributes]);
}

it('refuses everything while switched off', function () {
    config(['ai-assistant.enabled' => false]);
    StoreAssistant::fake(['x']);
    admin('ai-assistant.use');

    $body = $this->post('/admin/ai-assistant/chat', chatBody('Hello'))->assertOk()->streamedContent();

    expect(streamedText($body))->toBe('The AI assistant is switched off for this store.');
    StoreAssistant::assertNeverPrompted();
    expect(AssistantRequest::query()->sole()->status)->toBe('blocked');
});

it('limits requests per minute', function () {
    config(['ai-assistant.limits.per_minute' => 2]);
    StoreAssistant::fake(['a', 'b', 'c']);
    admin('ai-assistant.use');

    $this->post('/admin/ai-assistant/chat', chatBody('one'))->streamedContent();
    $this->post('/admin/ai-assistant/chat', chatBody('two'))->streamedContent();
    $body = $this->post('/admin/ai-assistant/chat', chatBody('three'))->streamedContent();

    expect(streamedText($body))->toStartWith('Too many requests.');
    StoreAssistant::assertPromptedTimes(2);
});

it('stops an admin at the daily token cap, and not the others', function () {
    config(['ai-assistant.limits.user_daily_tokens' => 1000]);
    StoreAssistant::fake(['ok', 'ok']);
    $rina = admin('ai-assistant.use');
    logged(['user_id' => $rina->id, 'tokens_in' => 800, 'tokens_out' => 300]);

    expect(streamedText($this->post('/admin/ai-assistant/chat', chatBody('Hello'))->streamedContent()))
        ->toBe('You\'ve reached your daily token limit for the AI assistant. Try again tomorrow.');

    admin('ai-assistant.use');
    expect(streamedText($this->post('/admin/ai-assistant/chat', chatBody('Hello'))->streamedContent()))->toBe('ok');
});

it('stops an admin at the daily cost cap, counting only today', function () {
    config(['ai-assistant.limits.user_daily_cost' => 1.00]);
    StoreAssistant::fake(['ok']);
    $rina = admin('ai-assistant.use');
    logged(['user_id' => $rina->id, 'cost' => 5, 'created_at' => now()->subDays(2)]);
    expect(streamedText($this->post('/admin/ai-assistant/chat', chatBody('Hello'))->streamedContent()))->toBe('ok');

    logged(['user_id' => $rina->id, 'cost' => 1.2]);
    expect(streamedText($this->post('/admin/ai-assistant/chat', chatBody('Hello'))->streamedContent()))
        ->toBe('You\'ve reached your daily spending limit for the AI assistant. Try again tomorrow.');
});

it('stops the whole store at the monthly caps', function (string $key, array $row, string $message) {
    config(["ai-assistant.limits.{$key}" => $key === 'monthly_cost' ? 10 : 5000, 'ai-assistant.limits.user_daily_cost' => null, 'ai-assistant.limits.user_daily_tokens' => null]);
    StoreAssistant::fake(['ok']);
    logged($row);
    admin('ai-assistant.use');

    expect(streamedText($this->post('/admin/ai-assistant/chat', chatBody('Halo, berapa pesanan hari ini?'))->streamedContent()))->toBe($message);
})->with([
    'tokens' => ['monthly_tokens', ['tokens_in' => 4000, 'tokens_out' => 1500], 'Batas token bulanan toko untuk asisten AI sudah habis. Hubungi pemilik toko.'],
    'cost' => ['monthly_cost', ['cost' => 10.5], 'Batas biaya bulanan toko untuk asisten AI sudah tercapai. Hubungi pemilik toko.'],
]);

it('caps the tokens of each reply', function () {
    config(['ai-assistant.limits.max_tokens_per_reply' => 777]);
    $user = admin('ai-assistant.use');

    expect((new StoreAssistant($user))->maxTokens())->toBe(777);
});

it('says when no provider has a key', function () {
    config(['ai-assistant.providers.openrouter.key' => null]);
    StoreAssistant::fake(['x']);
    admin('ai-assistant.use');

    expect(streamedText($this->post('/admin/ai-assistant/chat', chatBody('Hello'))->streamedContent()))->toContain('OPENROUTER_API_KEY');
});

it('refuses attachments that aren\'t images', function () {
    StoreAssistant::fake(['x']);
    admin('ai-assistant.use');
    $body = chatBody('What is this?');
    $body['messages'][0]['parts'][] = ['type' => 'file', 'mediaType' => 'application/pdf', 'url' => 'data:application/pdf;base64,'.base64_encode('%PDF-1.4')];

    expect(streamedText($this->post('/admin/ai-assistant/chat', $body)->streamedContent()))->toContain('Only images');
    StoreAssistant::assertNeverPrompted();
});
