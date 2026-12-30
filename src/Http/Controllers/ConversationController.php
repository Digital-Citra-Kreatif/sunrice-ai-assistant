<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Http\Controllers;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Vercel\Vercel;
use Sunrice\AiAssistant\Agent\ModelChain;
use Sunrice\AiAssistant\Attachments\Attachment;
use Sunrice\AiAssistant\Attachments\AttachmentStore;
use Sunrice\AiAssistant\Changes\Undo;
use Sunrice\AiAssistant\Guard\Redactor;
use Sunrice\AiAssistant\Limits\UsageLimiter;
use Sunrice\AiAssistant\Models\AssistantChange;
use Sunrice\AiAssistant\Permissions;
use Sunrice\AiAssistant\Settings\AssistantSettings;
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
            'enabled' => AssistantSettings::isOn(),
            'settingsUrl' => AssistantSettings::isAllowed() && $user->can(Permissions::SWITCH) ? route('sunrice.admin.settings.edit', AssistantSettings::key(), false) : null,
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
            'attachments' => [
                'types' => AttachmentStore::types(),
                'maxKb' => AttachmentStore::maxKb(),
                'maxTotalKb' => AttachmentStore::maxTotalKb(),
                'maxFiles' => AttachmentStore::maxFiles(),
            ],
            'urls' => [
                'chat' => route('sunrice.admin.ai-assistant.chat', [], false),
                'attachments' => route('sunrice.admin.ai-assistant.attachments.store', [], false),
                'base' => route('sunrice.admin.ai-assistant.index', [], false),
            ],
        ]);
    }

    /**
     * Past messages' file chips: each file's name and size (the
     * conversation keeps only its link).
     */
    private function withFileSizes(mixed $ui, Authenticatable $user): mixed
    {
        if (! is_array($ui)) {
            return $ui;
        }
        $ids = [];
        foreach ($ui as $message) {
            foreach ((array) ($message['parts'] ?? []) as $part) {
                if (is_array($part) && ($part['type'] ?? null) === 'file' && is_string($part['url'] ?? null) && ($id = Attachment::idFromUrl($part['url'])) !== null) {
                    $ids[] = $id;
                }
            }
        }
        if ($ids === []) {
            return $ui;
        }
        $files = Attachment::query()->whereKey(array_unique($ids))->where('user_id', (string) $user->getAuthIdentifier())->get()->keyBy('id');
        foreach ($ui as $m => $message) {
            foreach ((array) ($message['parts'] ?? []) as $p => $part) {
                $id = is_array($part) && ($part['type'] ?? null) === 'file' && is_string($part['url'] ?? null) ? Attachment::idFromUrl($part['url']) : null;
                $file = $id !== null ? $files->get($id) : null;
                if ($file instanceof Attachment) {
                    $ui[$m]['parts'][$p]['filename'] = $file->name;
                    $ui[$m]['parts'][$p]['providerMetadata'] = ['aia' => ['size' => $file->size]];
                }
            }
        }

        return $ui;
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
        $data = $request->validate(['title' => ['required', 'string', 'max:120']], attributes: ['title' => __('Name')]);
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
    private function payload(Conversation $conversation, Authenticatable&Authorizable $user): array
    {
        $messages = ConversationMessage::query()->where('conversation_id', $conversation->id)->orderBy('created_at')->orderBy('id')->get();
        $ui = $this->withFileSizes(Redactor::data(Vercel::toUiMessages($messages)), $user);
        $undo = app(Undo::class);
        $held = $this->cardIds($ui, 'change');
        $changes = AssistantChange::query()->where('conversation_id', $conversation->id)
            ->orWhere(fn (Builder $of) => $of->whereNull('conversation_id')->whereKey($held)->where('user_id', $user->getAuthIdentifier()))->orderBy('id')->get();
        $cards = $changes->mapWithKeys(fn (AssistantChange $c) => [$c->id => $undo->card($c, $user)])->all();
        $ui = $this->withLoose($ui, $messages, $changes->except($held), $cards);

        return [
            'id' => (string) $conversation->id,
            'title' => (string) $conversation->getAttribute('title'),
            'messages' => $ui,
            'changes' => $cards,
            'confirmations' => $this->confirmations($ui, $user),
        ];
    }

    /**
     * Past messages with how their answer ended, and with the changes that
     * no message holds (the answer broke off before it was kept), each
     * after what was said before it.
     *
     * @param  Collection<int, ConversationMessage>  $messages
     * @param  Collection<int, AssistantChange>  $loose
     * @param  array<int, array<string, mixed>>  $cards
     */
    private function withLoose(mixed $ui, Collection $messages, Collection $loose, array $cards): mixed
    {
        if (! is_array($ui)) {
            return $ui;
        }
        $drawn = fn (AssistantChange $change): array => ['id' => "change-{$change->id}", 'role' => 'assistant', 'parts' => [
            ['type' => "tool-{$change->tool}", 'toolCallId' => "change-{$change->id}", 'state' => 'output-available', 'input' => [], 'output' => ['change' => $cards[$change->id]]],
        ]];
        $all = [];
        foreach ($messages->values() as $index => $message) {
            while ($loose->isNotEmpty() && $loose->first()->created_at < $message->getAttribute('created_at')) {
                $all[] = $drawn($loose->shift());
            }
            $ended = $message->getAttribute('meta')['ended'] ?? ($message->status === MessageStatus::Failed ? 'error' : null);
            $all[] = $ui[$index] + ($ended === null ? [] : ['metadata' => ['ended' => $ended]]);
        }

        return [...$all, ...$loose->toBase()->map($drawn)->values()];
    }

    /**
     * Where the confirm cards in the chat stand now (they expire: a card
     * no longer known shows as expired).
     *
     * @return array<string, string>
     */
    private function confirmations(mixed $ui, Authenticatable $user): array
    {
        $gate = app(ConfirmationGate::class);
        $statuses = [];
        foreach ($this->cardIds($ui, 'confirmation') as $id) {
            $statuses[$id] = $gate->find($user, $id)['status'] ?? 'expired';
        }

        return $statuses;
    }

    /** @return ($card is 'change' ? list<int> : list<string>) the ids of the cards of this kind that the tools in the chat gave */
    private function cardIds(mixed $ui, string $card): array
    {
        $ids = [];
        $this->collectCardIds($ui, $card, $ids);

        return array_values(array_unique($ids));
    }

    /** @param  array<int, int|string>  $ids */
    private function collectCardIds(mixed $node, string $card, array &$ids): void
    {
        if (is_string($node)) {
            if (str_contains($node, "\"{$card}\"")) {
                $decoded = json_decode($node, true);
                if (is_array($decoded)) {
                    $this->collectCardIds($decoded, $card, $ids);
                }
            }

            return;
        }
        if (! is_array($node)) {
            return;
        }
        $id = is_array($node[$card] ?? null) ? $node[$card]['id'] ?? null : null;
        if ($card === 'change' ? is_int($id) : is_string($id) && preg_match('/^[0-9a-f]{40}$/', $id) === 1) {
            $ids[] = $id;
        }
        foreach ($node as $value) {
            $this->collectCardIds($value, $card, $ids);
        }
    }
}
