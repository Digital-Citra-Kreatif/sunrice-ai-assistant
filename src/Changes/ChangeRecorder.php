<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Changes;

use Sunrice\Admin\Activity\ActivityLog;
use Sunrice\AiAssistant\Models\AssistantChange;
use Sunrice\AiAssistant\Support\AssistantContext;

/** Records a change the assistant made: what it was before (for undo), and what the card shows. */
final class ChangeRecorder
{
    public function __construct(private readonly AssistantContext $context) {}

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  array<string, mixed>  $snapshot  what undo needs
     */
    public function record(string $area, string $kind, string $tool, string $subject, string $label, array $before, array $after, array $snapshot): AssistantChange
    {
        $user = $this->context->user ?? auth()->user();
        $change = AssistantChange::query()->create([
            'request_id' => $this->context->requestId,
            'conversation_id' => $this->context->conversationId,
            'user_id' => $user?->getAuthIdentifier(),
            'area' => $area,
            'kind' => $kind,
            'tool' => $tool,
            'subject' => $subject,
            'label' => mb_substr($label, 0, 250),
            'before' => $before,
            'after' => $after,
            'snapshot' => json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
        ]);
        $this->context->changes[] = $change;

        return $change;
    }

    /**
     * The activity log line for a change Sunrice's own action didn't log
     * (templates, stylesheets), marked as made by the AI assistant.
     *
     * @param  array<string, mixed>  $properties
     */
    public function activity(string $action, string $subjectType, string $subject, string $label, array $properties = []): void
    {
        $log = app(ActivityLog::class);
        $log->withSource('ai', 'AI assistant', fn () => $log->record($action, $subjectType, $subject, $label, $properties));
    }
}
