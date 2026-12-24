<?php

declare(strict_types=1);

use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Laravel\Ai\Models\Conversation;
use Sunrice\Admin\Users\Impersonation;
use Sunrice\AiAssistant\Agent\StoreAssistant;
use Sunrice\AiAssistant\Attachments\Attachment;
use Sunrice\AiAssistant\Models\AssistantRequest;
use Sunrice\AiAssistant\Permissions;

/** Every route of the assistant, by name, with the ids of what this person has. */
function assistantRoutes(array $ids): array
{
    $routes = array_filter(Route::getRoutes()->getRoutesByName(), fn (string $name): bool => str_starts_with($name, 'sunrice.admin.ai-assistant.'), ARRAY_FILTER_USE_KEY);

    return array_map(fn (RegisteredRoute $route): array => [
        $route->methods()[0],
        route($route->getName(), array_intersect_key($ids, array_flip($route->parameterNames())), false),
    ], $routes);
}

it('keeps every page and action of the assistant from someone who uses the panel as somebody else', function () {
    Storage::fake('local');
    StoreAssistant::fake(['The private answer.']);
    $mia = admin(Permissions::USE, Permissions::LOGS);
    $this->post('/admin/ai-assistant/chat', chatBody('My private question'))->assertOk()->streamedContent();
    Storage::disk('local')->put('note.txt', 'My private file');
    $file = Attachment::query()->create(['user_id' => (string) $mia->id, 'name' => 'note.txt', 'extension' => 'txt', 'mime' => 'text/plain', 'size' => 15, 'disk' => 'local', 'path' => 'note.txt']);
    $routes = assistantRoutes(['conversation' => Conversation::query()->sole()->id, 'attachment' => $file->id, 'assistantRequest' => AssistantRequest::query()->sole()->id, 'change' => 1, 'confirmation' => str_repeat('a', 40)]);
    expect(count($routes))->toBeGreaterThan(10);

    superAdmin();
    $this->post("/admin/users/{$mia->id}/actions/impersonate")->assertSessionHasNoErrors();
    expect(app(Impersonation::class)->active())->toBeTrue()->and(auth()->id())->toBe($mia->id);

    foreach ($routes as $name => [$method, $url]) {
        foreach (['page' => [], 'json' => ['Accept' => 'application/json']] as $kind => $headers) {
            $response = $this->call($method, $url, $method === 'POST' ? chatBody('Hello') : [], server: $this->transformHeadersToServerVars($headers));

            expect($response->getStatusCode())->toBe(403, "{$name} as {$kind}")
                ->and((string) $response->getContent())->not->toContain('private question')->not->toContain('private answer')->not->toContain('private file');
        }
    }
    expect(AssistantRequest::query()->count())->toBe(1);

    $this->get('/admin/ai-assistant')->assertInertia(fn (AssertableInertia $page) => $page->component('AiAssistant/Private')->missing('conversations'));
    $this->postJson('/admin/ai-assistant/chat', chatBody('Hello'))->assertJsonPath('message', 'Chats with the assistant are private.');
});
