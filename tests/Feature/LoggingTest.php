<?php

declare(strict_types=1);

use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\TextResponse;
use Sunrice\Admin\Preferences\Preferences;
use Sunrice\AiAssistant\Agent\StoreAssistant;
use Sunrice\AiAssistant\Http\Controllers\LogController;
use Sunrice\AiAssistant\Models\AssistantChange;
use Sunrice\AiAssistant\Models\AssistantRequest;

it('logs tokens without estimating cost', function () {
    StoreAssistant::fake([new TextResponse('Hello', new TextUsage(1000, 500), new Meta)]);
    admin('ai-assistant.use');

    $this->post('/admin/ai-assistant/chat', chatBody('Hi'))->streamedContent();

    $log = AssistantRequest::query()->sole();
    expect($log->tokens_in)->toBe(1000)->and($log->tokens_out)->toBe(500);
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
        ->and($log->error)->toContain('Failed over')->and($log->requested_model)->toBe('general');
});

it('uses the tier the admin picked, and only a configured one', function () {
    config(['ai-assistant.tiers.smart' => ['label' => 'Smart', 'provider' => 'openrouter', 'model' => 'anthropic/claude-opus-5.5']]);
    StoreAssistant::fake(['a', 'b']);
    admin('ai-assistant.use');

    $this->post('/admin/ai-assistant/chat', chatBody('Hi', ['tier' => 'smart']))->streamedContent();
    $this->post('/admin/ai-assistant/chat', chatBody('Hi', ['tier' => 'openrouter:some/expensive-model']))->streamedContent();

    $logs = AssistantRequest::query()->orderBy('id')->get();
    expect($logs->pluck('model')->all())->toBe(['anthropic/claude-opus-5.5', 'meta/muse-ember-1.1:free'])
        ->and($logs->pluck('requested_model')->all())->toBe(['smart', 'general']);
});

it('fails over when the provider sends an error before the reply starts', function () {
    StoreAssistant::fake(function (string $prompt, $attachments, $provider) {
        if ($provider->name() === 'ai-assistant-0') {
            throw new ProviderOverloadedException('Upstream overloaded');
        }

        return 'Answered by the next model.';
    });
    admin('ai-assistant.use');

    $body = $this->post('/admin/ai-assistant/chat', chatBody('Hi'))->streamedContent();

    expect(streamedText($body))->toBe('Answered by the next model.');
    $log = AssistantRequest::query()->sole();
    expect($log->fallback_index)->toBe(1)->and($log->error)->toContain('Failed over');
    // The failed attempt left nothing in the conversation: one question, one answer.
    expect(ConversationMessage::query()->where('conversation_id', $log->conversation_id)->count())->toBe(2);
});

it('does not fail over once a changing tool ran', function () {
    superAdmin();
    $product = product('Rak Buku');
    $calls = 0;
    StoreAssistant::fake(function (string $prompt, $attachments, $provider) use (&$calls, $product) {
        $calls++;
        if ($calls === 1) {
            return new ToolCall('call_0', 'find_tools', ['groups' => ['content']]);
        }
        if ($calls === 2) {
            return new ToolCall('call_1', 'cms_save_entry', ['id' => $product->entry_id, 'title' => 'Rak Buku Jati']);
        }
        throw RateLimitedException::forProvider('openrouter');
    });

    $this->post('/admin/ai-assistant/chat', chatBody('Rename it'))->streamedContent();

    $log = AssistantRequest::query()->sole();
    expect($log->status)->toBe('error')->and($log->error)->not->toContain('Failed over')
        ->and(AssistantChange::query()->count())->toBe(1);
})->skip(fn () => ! class_exists(ToolCall::class));

it('logs a failed request with its error', function () {
    config(['ai-assistant.tiers.general.fallbacks' => []]);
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
        new ToolCall('call_0', 'find_tools', ['groups' => ['content']]),
        new ToolCall('call_1', 'cms_save_entry', ['id' => $product->entry_id, 'title' => 'Rak Buku Jati']),
        'I renamed it to Rak Buku Jati.',
    ]);

    $body = $this->post('/admin/ai-assistant/chat', chatBody('Rename Rak Buku to Rak Buku Jati'))->streamedContent();

    expect($body)->toContain('"type":"tool-input-available"')->toContain('"type":"tool-output-available"')->toContain('change_id')
        ->and(streamedText($body))->toBe('I renamed it to Rak Buku Jati.');
    $log = AssistantRequest::query()->sole();
    expect($log->tool_calls)->toHaveCount(2)->and($log->tool_calls[1]['name'])->toBe('cms_save_entry')->and($log->tool_calls[1]['ok'])->toBeTrue();
    $change = AssistantChange::query()->sole();
    expect($change->request_id)->toBe($log->id)->and($change->conversation_id)->toBe($log->conversation_id);

    // The conversation brings the card back with its state.
    $this->getJson("/admin/ai-assistant/conversations/{$log->conversation_id}")->assertOk()
        ->assertJsonPath("changes.{$change->id}.kind", 'journal')->assertJsonPath("changes.{$change->id}.reverted", false);
});

it('shows the log and one request\'s details to those who may see them', function () {
    StoreAssistant::fake(['Hello there']);
    admin('ai-assistant.use', 'ai-assistant.logs.view');
    $this->post('/admin/ai-assistant/chat', chatBody('Hi'))->streamedContent();
    $id = AssistantRequest::query()->sole()->id;

    $this->get('/admin/ai-assistant/logs?status=ok')->assertOk()->assertInertia(fn ($page) => $page
        ->has('requests.data', 1)
        ->where('requests.data.0.prompt', 'Hi')
        ->missing('requests.data.0.cost'));
    // Each request has its own address.
    $this->get("/admin/ai-assistant/logs/{$id}")->assertOk()->assertInertia(fn ($page) => $page->component('AiAssistant/Log')
        ->where('request.response', 'Hello there')
        ->where('request.user_agent', 'Symfony')
        ->missing('request.cost'));
    $this->get('/admin/ai-assistant/usage')->assertOk()->assertInertia(fn ($page) => $page
        ->where('usage.today.requests', 1)
        ->missing('usage.today.cost')
        ->missing('usage.month.cost')
        ->missing('usage.limits.user_daily_cost')
        ->missing('usage.limits.monthly_cost')
        ->missing('days.0.cost')
        ->missing('byUser.0.cost')
        ->missing('byModel.0.cost'));
});

it('says in a sentence why there is no answer, and keeps the error for developers', function (string $status, string $error, ?string $reason) {
    admin('ai-assistant.logs.view');
    $id = AssistantRequest::query()->create(['status' => $status, 'prompt' => 'Hi', 'error' => $error])->id;

    $this->get('/admin/ai-assistant/logs')->assertInertia(fn ($page) => $page->where('requests.data.0.reason', $reason)->missing('requests.data.0.error'));
    $this->get("/admin/ai-assistant/logs/{$id}")->assertInertia(fn ($page) => $page->where('request.reason', $reason)->where('request.error', $error));
})->with([
    ['error', 'RateLimitedException: AI provider [openrouter] is rate limiting. | Failed over: openrouter (a/b): x', 'The AI provider was too busy.'],
    ['error', 'RuntimeException: boom', 'Something went wrong while answering.'],
    ['refused', 'Refused: system, code or secrets', 'It was about code, the system or secrets.'],
    ['refused', 'Refused: not about the store', 'It wasn\'t about the store.'],
    ['blocked', AssistantRequest::NO_PROVIDER, 'The AI assistant isn\'t set up yet.'],
    ['blocked', 'Too many requests. Try again in 5 seconds.', 'Too many requests. Try again in 5 seconds.'],
    ['ok', 'Failed over: openrouter (a/b): x', null],
]);

it('says which requests the log shows, in the page size the person chose', function () {
    $user = admin('ai-assistant.logs.view');
    foreach (range(1, 60) as $n) {
        AssistantRequest::query()->create(['status' => $n > 30 ? 'ok' : 'error', 'prompt' => "Question {$n}"]);
    }

    $this->get('/admin/ai-assistant/logs?page=2')->assertInertia(fn ($page) => $page->where('requests.from', 51)->where('requests.to', 60)->where('requests.total', 60)->where('requests.nextUrl', null));
    app(Preferences::class)->set($user, LogController::PREFERENCES, ['columns' => null, 'perPage' => 25]);
    $this->get('/admin/ai-assistant/logs?status=ok')->assertInertia(fn ($page) => $page->where('requests.perPage', 25)->where('requests.pages', 2)
        ->where('requests.nextUrl', fn (string $url): bool => str_contains($url, 'status=ok')));
    $this->get('/admin/ai-assistant/logs?per_page=100')->assertInertia(fn ($page) => $page->where('requests.perPage', 100)->has('requests.data', 60));
});

it('prunes log entries older than the retention period', function () {
    config(['ai-assistant.log.keep_days' => 30]);
    AssistantRequest::query()->create(['status' => 'ok', 'created_at' => now()->subDays(31)]);
    AssistantRequest::query()->create(['status' => 'ok', 'created_at' => now()->subDays(29)]);

    $this->artisan('ai-assistant:prune')->assertSuccessful();

    expect(AssistantRequest::query()->count())->toBe(1);
});

it('matches the usage page summary totals with the sum of the by-admin and by-model tables', function () {
    $viewer = admin('ai-assistant.use', 'ai-assistant.logs.view');
    $other = admin('ai-assistant.use');
    $this->actingAs($viewer);

    // Counted requests this month across two admins and two models.
    AssistantRequest::query()->create(['user_id' => $viewer->id, 'user_name' => $viewer->name, 'status' => 'ok', 'model' => 'meta/muse-ember-1.1:free', 'tokens_in' => 12000, 'tokens_out' => 500, 'counts_toward_limits' => true]);
    AssistantRequest::query()->create(['user_id' => $viewer->id, 'user_name' => $viewer->name, 'status' => 'refused', 'model' => 'meta/muse-ember-1.1:free', 'tokens_in' => 220, 'tokens_out' => 80, 'counts_toward_limits' => true]);
    AssistantRequest::query()->create(['user_id' => $other->id, 'user_name' => $other->name, 'status' => 'ok', 'model' => 'openai/gpt-6.2-sol', 'tokens_in' => 8000, 'tokens_out' => 400, 'counts_toward_limits' => true]);

    // Reset requests this month (counts_toward_limits = false) must not cause a mismatch.
    AssistantRequest::query()->create(['user_id' => $viewer->id, 'user_name' => $viewer->name, 'status' => 'ok', 'model' => 'meta/muse-ember-1.1:free', 'tokens_in' => 50000, 'tokens_out' => 2000, 'counts_toward_limits' => false]);

    // Last month's request must not be included in this month's totals.
    AssistantRequest::query()->create(['user_id' => $viewer->id, 'user_name' => $viewer->name, 'status' => 'ok', 'model' => 'meta/muse-ember-1.1:free', 'tokens_in' => 99000, 'tokens_out' => 1000, 'counts_toward_limits' => true, 'created_at' => now()->subMonth()->startOfMonth()]);

    $this->get('/admin/ai-assistant/usage')->assertOk()->assertInertia(function ($page) {
        $props = $page->toArray()['props'];
        $byUser = collect($props['byUser']);
        $byModel = collect($props['byModel']);

        expect($props['usage']['month']['requests'])->toBe(3)
            ->and($props['usage']['month']['tokens'])->toBe(21200)
            ->and($props['excluded'])->toBe(1)
            ->and($byUser->sum('requests'))->toBe($props['usage']['month']['requests'])
            ->and($byUser->sum(fn ($r) => $r['tokens_in'] + $r['tokens_out']))->toBe($props['usage']['month']['tokens'])
            ->and($byModel->sum('requests'))->toBe($props['usage']['month']['requests'])
            ->and($byModel->sum(fn ($r) => $r['tokens_in'] + $r['tokens_out']))->toBe($props['usage']['month']['tokens']);
    });
});
