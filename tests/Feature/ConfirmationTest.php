<?php

declare(strict_types=1);

use Illuminate\Support\Str;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use Sunrice\AiAssistant\Agent\StoreAgent;
use Sunrice\AiAssistant\Agent\StoreAssistant;
use Sunrice\AiAssistant\Guard\TopicCheckAgent;
use Sunrice\AiAssistant\Limits\UsageLimiter;
use Sunrice\AiAssistant\Models\AssistantChange;
use Sunrice\AiAssistant\Models\AssistantRequest;
use Sunrice\AiAssistant\Tools\ConfirmationGate;
use Sunrice\Commerce\Features\Features;
use Sunrice\Commerce\Settings\StoreSettings;

beforeEach(fn () => superAdmin());

function wishlistOn(): bool
{
    app()->forgetInstance(StoreSettings::class);
    app()->forgetInstance(Features::class);

    return app(Features::class)->switchedOn('wishlist');
}

it('asks the admin on a card instead of letting the model confirm', function () {
    $before = wishlistOn();

    // The model sends confirm: true on its own: not enough.
    $result = useTool('commerce_set_store_feature', ['feature' => 'wishlist', 'on' => ! $before, 'confirm' => true]);

    expect($result['needs_confirmation'])->toBeTrue()
        ->and($result['confirmation']['status'])->toBe('pending')
        ->and($result['confirmation']['tool'])->toBe('commerce_set_store_feature')
        ->and(wishlistOn())->toBe($before)
        ->and(AssistantChange::query()->count())->toBe(0);
});

it('runs the call once the admin pressed Confirm, and only that exact call', function () {
    $before = wishlistOn();
    $card = useTool('commerce_set_store_feature', ['feature' => 'wishlist', 'on' => ! $before])['confirmation'];

    $this->postJson("/admin/ai-assistant/confirmations/{$card['id']}/approve")->assertOk()->assertJsonPath('confirmation.status', 'approved');

    // Other arguments: still asks.
    expect(useTool('commerce_set_store_feature', ['feature' => 'vouchers', 'on' => false, 'confirm' => true]))->toHaveKey('needs_confirmation', true);

    $result = useTool('commerce_set_store_feature', ['feature' => 'wishlist', 'on' => ! $before, 'confirm' => true]);
    expect($result['changed'])->toBeTrue()->and(wishlistOn())->toBe(! $before)
        ->and(app(ConfirmationGate::class)->find(auth()->user(), $card['id'])['status'])->toBe('used');

    // Used up: the same call asks again.
    expect(useTool('commerce_set_store_feature', ['feature' => 'wishlist', 'on' => $before, 'confirm' => true]))->toHaveKey('needs_confirmation', true);
});

it('does nothing after Cancel, and shows each card\'s state when the chat is reopened', function () {
    $card = useTool('commerce_set_store_feature', ['feature' => 'wishlist', 'on' => ! wishlistOn()])['confirmation'];

    $this->postJson("/admin/ai-assistant/confirmations/{$card['id']}/cancel")->assertOk()->assertJsonPath('confirmation.status', 'cancelled');
    $this->postJson("/admin/ai-assistant/confirmations/{$card['id']}/approve")->assertOk()->assertJsonPath('confirmation.status', 'cancelled');

    $user = auth()->user();
    $conversation = Conversation::query()->create([
        'id' => (string) Str::uuid(),
        'participant_type' => Conversation::participantType($user),
        'participant_id' => Conversation::participantKey($user),
        'title' => 'Wishlist',
    ]);
    ConversationMessage::query()->create([
        'id' => (string) Str::uuid(),
        'conversation_id' => $conversation->id,
        'participant_type' => Conversation::participantType($user),
        'participant_id' => Conversation::participantKey($user),
        'agent' => StoreAgent::class,
        'role' => 'assistant',
        'content' => '',
        'attachments' => [],
        'steps' => [[
            'tool_calls' => [[
                'id' => 'call-1',
                'name' => 'commerce_set_store_feature',
                'arguments' => ['feature' => 'wishlist', 'on' => true],
                'result' => json_encode(['needs_confirmation' => true, 'confirmation' => $card]),
            ]],
        ]],
        'usage' => [],
        'meta' => [],
        'status' => 'completed',
    ]);

    $this->getJson("/admin/ai-assistant/conversations/{$conversation->id}")
        ->assertOk()
        ->assertJsonPath("confirmations.{$card['id']}", 'cancelled');

    $result = useTool('commerce_set_store_feature', ['feature' => 'wishlist', 'on' => ! wishlistOn(), 'confirm' => true]);
    expect($result)->toHaveKey('needs_confirmation', true);
});

it('says on the card that a change has no Undo, for the tools the configuration names', function () {
    $card = fn (string $feature): array => useTool('commerce_set_store_feature', ['feature' => $feature, 'on' => ! app(Features::class)->switchedOn($feature)])['confirmation'];
    expect($card('wishlist'))->not->toHaveKey('undoable');

    config()->set('ai-assistant.tools.irreversible', ['commerce_set_store_feature']);
    $asked = $card('vouchers');

    expect($asked['undoable'])->toBeFalse()
        ->and(app(ConfirmationGate::class)->find(auth()->user(), $asked['id'])['undoable'])->toBeFalse();
});

it('keeps each admin\'s cards to themselves', function () {
    $card = useTool('commerce_set_store_feature', ['feature' => 'wishlist', 'on' => ! wishlistOn()])['confirmation'];

    admin('ai-assistant.use');
    $this->postJson("/admin/ai-assistant/confirmations/{$card['id']}/approve")->assertNotFound();
});

it('resets an admin\'s usage for today, so it no longer counts toward their limits', function () {
    $user = admin('ai-assistant.use');
    AssistantRequest::query()->create(['user_id' => $user->id, 'status' => 'ok', 'tokens_in' => 250000, 'tokens_out' => 50000]);
    AssistantRequest::query()->create(['user_id' => $user->id, 'status' => 'ok', 'tokens_in' => 10, 'tokens_out' => 10, 'created_at' => now()->subDays(2)]);

    $this->artisan('ai-assistant:reset-usage', ['user' => $user->email])->assertSuccessful();

    $usage = app(UsageLimiter::class)->usage($user);
    expect($usage['today']['tokens'])->toBe(0)
        ->and(AssistantRequest::query()->count())->toBe(2);
});

it('doesn\'t topic-check the message the chat sends after Confirm, once', function () {
    config(['ai-assistant.guard.topic_check' => true]);
    TopicCheckAgent::fake(['OFFTOPIC', 'OFFTOPIC']);
    StoreAssistant::fake(['Done: moved to the trash.']);
    $card = useTool('commerce_set_store_feature', ['feature' => 'wishlist', 'on' => ! wishlistOn()])['confirmation'];
    $this->postJson("/admin/ai-assistant/confirmations/{$card['id']}/approve")->assertOk();

    expect(streamedText($this->post('/admin/ai-assistant/chat', chatBody('Confirmed, go ahead.'))->streamedContent()))->toBe('Done: moved to the trash.')
        // Only that one message: the next is checked again.
        ->and(streamedText($this->post('/admin/ai-assistant/chat', chatBody('Confirmed, go ahead.'))->streamedContent()))->toContain('store');
});

it('tells the model the exact call to repeat', function () {
    $before = wishlistOn();
    $asked = useTool('commerce_set_store_feature', ['feature' => 'wishlist', 'on' => ! $before]);
    expect($asked['call_after_confirm'])->toBe(['feature' => 'wishlist', 'on' => ! $before, 'confirm' => true]);
    $this->postJson("/admin/ai-assistant/confirmations/{$asked['confirmation']['id']}/approve")->assertOk();

    expect(useTool('commerce_set_store_feature', $asked['call_after_confirm'])['changed'])->toBeTrue()
        ->and(wishlistOn())->toBe(! $before);
});

it('runs the confirmed call even when the model leaves out confirm: true', function () {
    $before = wishlistOn();
    $asked = useTool('commerce_set_store_feature', ['feature' => 'wishlist', 'on' => ! $before]);
    $this->postJson("/admin/ai-assistant/confirmations/{$asked['confirmation']['id']}/approve")->assertOk();

    expect(useTool('commerce_set_store_feature', ['feature' => 'wishlist', 'on' => ! $before])['changed'] ?? null)->toBeTrue()
        ->and(wishlistOn())->toBe(! $before)
        // Used up: the same call asks again.
        ->and(useTool('commerce_set_store_feature', ['feature' => 'wishlist', 'on' => $before]))->toHaveKey('needs_confirmation', true);
});
