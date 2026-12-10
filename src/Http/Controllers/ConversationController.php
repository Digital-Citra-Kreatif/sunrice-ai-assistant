<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Http\Controllers;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Vercel\Vercel;
use Sunrice\AiAssistant\Agent\ModelChain;
use Sunrice\AiAssistant\Guard\Redactor;
use Sunrice\AiAssistant\Limits\UsageLimiter;
use Sunrice\AiAssistant\Models\AssistantChange;
use Sunrice\AiAssistant\Permissions;
use Sunrice\AiAssistant\Tools\ConfirmationGate;
use Sunrice\AiAssistant\Tools\ToolRegistry;

/** The chat page, and the admin's own conversations (nobody else's). */
final class ConversationController
{
    public function page(Request $request, ModelChain $chain, UsageLimiter $limiter, ToolRegistry $registry, ?string $conversation = null): Response
    {
        /** @var Authenticatable&Authorizable $user */
        $user = $request->user();
        $open = $conversation !== null ? $this->conversation($user, $conversation) : null;
        if ($conversation !== null && $open === null) {
            abort(404);
        }

        return Inertia::render('AiAssistant/Chat', [
            'enabled' => (bool) config('ai-assistant.enabled', true),
            'tiers' => $chain->options(),
            'defaultTier' => $chain->defaultTier(),
            'hasProvider' => $chain->chain() !== [],
            'areas' => collect(Permissions::AREAS)->map(fn (string $permission) => $user->can($permission))->all(),
            'tools' => collect($registry->for($user))->map(fn ($tool) => ['name' => $tool->name(), 'area' => $tool->area()])->values(),
            'showToolCalls' => (bool) config('ai-assistant.tools.show_calls', false),
            'usage' => $limiter->usage($user),
            'canViewLogs' => $user->can(Permissions::LOGS),
            'conversations' => $this->list($user),
            'conversation' => $open !== null ? $this->payload($open, $user) : null,
            'attachments' => ['types' => array_values((array) config('ai-assistant.limits.attachment_types', [])), 'maxKb' => (int) config('ai-assistant.limits.attachment_kb', 4096)],
            'urls' => [
                'chat' => route('sunrice.admin.ai-assistant.chat', [], false),
                'base' => route('sunrice.admin.ai-assistant.index', [], false),
            ],
        ]);
    }

    /** The admin's chats, and their usage (the chat refreshes both after each reply). */
    public function index(Request $request, UsageLimiter $limiter): JsonResponse
    {
        return response()->json([
            'conversations' => $this->list($request->user(), (string) $request->query('search', '')),
            'usage' => $limiter->usage($request->user()),
        ]);
    }

    public function show(Request $request, string $conversation): JsonResponse
    {
        $open = $this->conversation($request->user(), $conversation) ?? abort(404);

        return response()->json($this->payload($open, $request->user()));
    }

    public function rename(Request $request, string $conversation): JsonResponse
    {
        $open = $this->conversation($request->user(), $conversation) ?? abort(404);
        $data = $request->validate(['title' => ['required', 'string', 'max:120']]);
        $open->forceFill(['title' => $data['title']])->save();

        return response()->json(['id' => $open->id, 'title' => $open->getAttribute('title')]);
    }

    /** @return list<array{id: string, title: string, updated_at: string|null}> */
    private function list(Authenticatable $user, string $search = ''): array
    {
        return $this->query($user)
            ->when($search !== '', fn (Builder $q) => $q->where('title', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%'))
            ->orderByDesc('updated_at')->limit(100)->get(['id', 'title', 'updated_at'])
            ->map(fn (Conversation $c) => ['id' => (string) $c->id, 'title' => (string) $c->getAttribute('title'), 'updated_at' => $c->getAttribute('updated_at')?->toIso8601String()])
            ->values()->all();
    }

    /** @return Builder<Conversation> */
    private function query(Authenticatable $user): Builder
    {
        return Conversation::query()->where('participant_type', Conversation::participantType($user))->where('participant_id', Conversation::participantKey($user));
    }

    private function conversation(Authenticatable $user, string $id): ?Conversation
    {
        /** @var Conversation|null */
        return $this->query($user)->whereKey($id)->first();
    }

    /** @return array<string, mixed> */
    private function payload(Conversation $conversation, Authenticatable $user): array
    {
        $messages = ConversationMessage::query()->where('conversation_id', $conversation->id)->orderBy('created_at')->orderBy('id')->get();
        $ui = Redactor::data(Vercel::toUiMessages($messages));
        $changes = AssistantChange::query()->where('conversation_id', $conversation->id)->orderBy('id')->get();

        return [
            'id' => (string) $conversation->id,
            'title' => (string) $conversation->getAttribute('title'),
            'messages' => $ui,
            'changes' => $changes->mapWithKeys(fn (AssistantChange $c) => [$c->id => $c->card()])->all(),
            'confirmations' => $this->confirmations($ui, $user),
        ];
    }

    /**
     * Where the confirm cards in the chat stand now (they expire: a card
     * no longer known shows as expired).
     *
     * @return array<string, string>
     */
    private function confirmations(mixed $ui, Authenticatable $user): array
    {
        $ids = [];
        $this->collectConfirmationIds($ui, $ids);
        $gate = app(ConfirmationGate::class);
        $statuses = [];
        foreach (array_unique($ids) as $id) {
            $statuses[$id] = $gate->find($user, $id)['status'] ?? 'expired';
        }

        return $statuses;
    }

    /** @param  list<string>  $ids */
    private function collectConfirmationIds(mixed $node, array &$ids): void
    {
        if (is_string($node)) {
            if (str_contains($node, '"confirmation"')) {
                $decoded = json_decode($node, true);
                if (is_array($decoded)) {
                    $this->collectConfirmationIds($decoded, $ids);
                }
            }

            return;
        }
        if (! is_array($node)) {
            return;
        }
        $id = $node['confirmation']['id'] ?? null;
        if (is_string($id) && preg_match('/^[0-9a-f]{40}$/', $id) === 1) {
            $ids[] = $id;
        }
        foreach ($node as $value) {
            $this->collectConfirmationIds($value, $ids);
        }
    }
}
