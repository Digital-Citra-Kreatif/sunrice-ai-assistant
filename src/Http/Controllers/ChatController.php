<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Http\Controllers;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Responses\StreamedAgentResponse;
use Laravel\Ai\Streaming\Events\StreamStart;
use Laravel\Ai\Vercel\Vercel;
use Sunrice\AiAssistant\Agent\FailoverStream;
use Sunrice\AiAssistant\Agent\ModelChain;
use Sunrice\AiAssistant\Agent\StoreAssistant;
use Sunrice\AiAssistant\Attachments\Attachment;
use Sunrice\AiAssistant\Attachments\AttachmentStore;
use Sunrice\AiAssistant\Guard\Redactor;
use Sunrice\AiAssistant\Guard\TopicGuard;
use Sunrice\AiAssistant\Http\Stream\AssistantProtocol;
use Sunrice\AiAssistant\Http\Stream\CannedReply;
use Sunrice\AiAssistant\Limits\UsageLimiter;
use Sunrice\AiAssistant\Models\AssistantChange;
use Sunrice\AiAssistant\Models\AssistantRequest;
use Sunrice\AiAssistant\Support\AssistantContext;
use Sunrice\AiAssistant\Tools\ConfirmationGate;
use Sunrice\AiAssistant\Tools\ToolRegistry;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * POST /admin/ai-assistant/chat: one turn of the chat, streamed in the
 * Vercel AI SDK UI message stream protocol. Body: messages (useChat's,
 * only the newest is used: the conversation is kept on the server),
 * conversation_id, tier (a key of config('ai-assistant.tiers')).
 *
 * In order: the kill switch and limits, the topic check, then the
 * assistant with the admin's tools and the tier's models; every request
 * is logged, whatever happens to it, with the real provider and model
 * (only the log shows them).
 */
final class ChatController
{
    public function __invoke(Request $request, UsageLimiter $limiter, TopicGuard $guard, ModelChain $chain, ToolRegistry $registry, AssistantContext $context): Response
    {
        $request->validate([
            'messages' => ['required', 'array', 'min:1'],
            'conversation_id' => ['nullable', 'string', 'uuid'],
            'tier' => ['nullable', 'string', 'max:100'],
        ]);
        /** @var Authenticatable&Authorizable $user */
        $user = $request->user();
        $message = Vercel::chat($request)->message();
        if (! $message instanceof UserMessage) {
            abort(422, 'Send a message.');
        }
        $text = trim((string) $message->content);
        $language = TopicGuard::language($text, app()->getLocale());
        $context->language = $language;
        $conversationId = $request->input('conversation_id');
        if (is_string($conversationId) && ! $this->owns($user, $conversationId)) {
            abort(404);
        }
        $choice = $request->input('tier');
        $choice = is_string($choice) && $chain->allowed($choice) ? $choice : $chain->defaultTier();

        $log = AssistantRequest::query()->create([
            'user_id' => $user->getAuthIdentifier(),
            'user_name' => (string) (data_get($user, 'name') ?? data_get($user, 'email')),
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 500, ''),
            'conversation_id' => $conversationId,
            'status' => AssistantRequest::PENDING,
            'requested_model' => $choice,
            'prompt' => $this->clip(Redactor::text($text).($message->attachments->isNotEmpty() ? "\n[".$message->attachments->count().' attachment(s)]' : '')),
        ]);
        $context->requestId = $log->id;
        $context->conversationId = is_string($conversationId) ? $conversationId : null;
        $context->user = $user;
        $metadata = ['conversationId' => $context->conversationId, 'requestId' => $log->id];

        if (($blocked = $limiter->blocked($user, $language)) !== null) {
            $log->update(['status' => AssistantRequest::BLOCKED, 'error' => $blocked, 'response' => $blocked]);

            return CannedReply::response($blocked, $metadata + ['blocked' => true]);
        }
        $limiter->hit($user);

        [$invalid, $attachmentIds] = $this->attachments($message, $user);
        if ($invalid !== null) {
            $log->update(['status' => AssistantRequest::BLOCKED, 'error' => $invalid, 'response' => $invalid]);

            return CannedReply::response($invalid, $metadata + ['blocked' => true]);
        }

        // Files alone (no words) need no topic check: there is nothing to judge yet.
        // Nor does the message right after a Confirm: on its own ("Confirmed, go ahead.") it looks off-topic.
        // Always asked: it also ends the previous Confirm's turn.
        $confirmed = app(ConfirmationGate::class)->justApproved($user);
        $verdict = ($text === '' && $attachmentIds !== []) || $confirmed ? TopicGuard::ALLOW : $guard->check($text, $choice);
        if ($guard->usage !== null) {
            $log->tokens_in += $guard->usage->inputTokens;
            $log->tokens_out += $guard->usage->outputTokens;
        }
        if ($verdict !== TopicGuard::ALLOW) {
            $reply = TopicGuard::refusal($verdict, $language);
            $log->fill(['status' => AssistantRequest::REFUSED, 'error' => $verdict === TopicGuard::SENSITIVE ? 'Refused: system, code or secrets' : 'Refused: not about the store',
                'response' => $reply, 'model' => $guard->model])->save();

            return CannedReply::response($reply, $metadata + ['refused' => $verdict]);
        }

        if ($guard->usage !== null) {
            // Persist the topic cost even if the subsequent stream fails to start.
            $log->save();
            if (($blocked = $limiter->tokenBlock($user, $language)) !== null) {
                $log->update(['status' => AssistantRequest::BLOCKED, 'error' => $blocked, 'response' => $blocked, 'model' => $guard->model]);

                return CannedReply::response($blocked, $metadata + ['blocked' => true]);
            }
        }

        $steps = $chain->chain($choice);
        if ($steps === []) {
            $reply = $language === 'id'
                ? 'Belum ada penyedia AI yang disiapkan. Pemilik toko perlu mengisi OPENROUTER_API_KEY (atau penyedia lain) di .env.'
                : 'No AI provider is set up yet. The store owner needs to set OPENROUTER_API_KEY (or another provider\'s key) in .env.';
            $log->update(['status' => AssistantRequest::BLOCKED, 'error' => 'No provider with a key', 'response' => $reply]);

            return CannedReply::response($reply, $metadata + ['blocked' => true]);
        }
        $providers = $chain->register($steps);
        config(['ai.conversations.generate_title' => false]);

        $failovers = [];
        $tools = $registry->for($user);
        $started = hrtime(true);

        // The tier's models in turn, until one starts answering (FailoverStream).
        $stream = FailoverStream::make($providers, $context->conversationId, $context,
            function (array $provider, ?string $conversation) use ($user, $tools, $language, $message) {
                $agent = new StoreAssistant($user, $tools, $provider, $language);
                $agent->continueOrStart($conversation, $user);

                return $agent->stream($message);
            },
            function (string $alias, string $model, string $why) use (&$failovers, $steps): void {
                $failovers[] = ($steps[ModelChain::indexOf($alias)]['provider'] ?? $alias).' ('.$model.'): '.$why;
            })
            ->then(function (StreamedAgentResponse $response) use ($log, $context, $steps, $started, $attachmentIds, &$failovers): void {
                $alias = $response->meta->provider;
                $index = ModelChain::indexOf($alias);
                $start = $response->events->first(fn ($e) => $e instanceof StreamStart);
                $model = $response->meta->model ?? ($start instanceof StreamStart ? $start->model : null) ?? ($steps[$index]['model'] ?? null);
                $in = $log->tokens_in + $response->usage->inputTokens;
                $out = $log->tokens_out + $response->usage->outputTokens;
                $conversation = $response->conversationId ?? $context->conversationId;
                $log->fill([
                    'status' => AssistantRequest::OK,
                    'conversation_id' => $conversation,
                    'provider' => $steps[$index]['provider'] ?? $alias,
                    'model' => $model,
                    'fallback_index' => $index,
                    'response' => $this->clip(Redactor::text($response->text)),
                    'tool_calls' => $this->toolCalls($context),
                    'error' => $failovers === [] ? null : 'Failed over: '.implode('; ', $failovers),
                    'tokens_in' => $in,
                    'tokens_out' => $out,
                    'latency_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
                ])->save();
                if ($conversation !== null && $attachmentIds !== []) {
                    Attachment::query()->whereKey($attachmentIds)->whereNull('conversation_id')->update(['conversation_id' => $conversation]);
                }
                if ($conversation !== null) {
                    AssistantChange::query()->where('request_id', $log->id)->update(['conversation_id' => $conversation]);
                }
            })
            ->catch(function (Throwable $e) use ($log, $context, $started, &$failovers): void {
                $log->fill([
                    'status' => AssistantRequest::ERROR,
                    'error' => Str::limit(Redactor::text(class_basename($e).': '.$e->getMessage().($failovers === [] ? '' : ' | Failed over: '.implode('; ', $failovers))), 2000),
                    'tool_calls' => $this->toolCalls($context),
                    'latency_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
                ])->save();
            });

        $response = $stream->usingProtocol(new AssistantProtocol($context, $language))->toResponse($request);
        $response->headers->set('X-Accel-Buffering', 'no');

        return $response;
    }

    private function owns(Authenticatable $user, string $conversationId): bool
    {
        return Conversation::query()->whereKey($conversationId)
            ->where('participant_type', Conversation::participantType($user))
            ->where('participant_id', Conversation::participantKey($user))->exists();
    }

    /**
     * Each file must be one the admin attached in this chat (uploaded to
     * the attachments endpoint): never a link for the server to fetch, nor
     * file content in the message. Within the per-message limits.
     *
     * @return array{0: ?string, 1: list<string>} the refusal, or the attachment ids
     */
    private function attachments(UserMessage $message, Authenticatable $user): array
    {
        $ids = [];
        foreach ($message->attachments as $file) {
            $id = isset($file->url) && is_string($file->url) ? Attachment::idFromUrl($file->url) : null;
            if ($id === null) {
                return ['Attach files with the attach button.', []];
            }
            $ids[] = $id;
        }
        $ids = array_values(array_unique($ids));
        if (count($ids) > AttachmentStore::maxFiles()) {
            return ['At most '.AttachmentStore::maxFiles().' files can be attached to one message.', []];
        }
        $files = $ids === [] ? collect() : app(AttachmentStore::class)->owned($ids, $user->getAuthIdentifier());
        if ($files === null) {
            return ['An attached file could not be found. Attach it again.', []];
        }
        if ($files->sum('size') > AttachmentStore::maxTotalKb() * 1024) {
            return ['The files attached to one message may be at most '.AttachmentStore::readable(AttachmentStore::maxTotalKb()).' together.', []];
        }

        return [null, $ids];
    }

    /** @return list<array<string, mixed>> */
    private function toolCalls(AssistantContext $context): array
    {
        return array_map(fn (array $call) => [...$call, 'input' => Str::limit((string) json_encode($call['input'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 4000)], $context->toolCalls);
    }

    private function clip(string $text): string
    {
        return Str::limit($text, (int) config('ai-assistant.log.max_chars', 20000));
    }
}
