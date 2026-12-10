<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Changes;

use Illuminate\Database\Eloquent\Model;
use Sunrice\Admin\Ai\CodeBackupFailed;
use Sunrice\Admin\Ai\CodeBackups;
use Sunrice\AiAssistant\Support\AssistantContext;

/**
 * Backs up a theme file (template, stylesheet) before the assistant
 * changes it, with Sunrice's CodeBackups: the same folders and restore
 * (the code_backups tool) as MCP agents use.
 * storage/app/ai-backups/{YYYYMMDD-HHMMSS}-{tool}-{6 random}/{path from
 * the project root}, and a manifest.json with the admin, the tool, the
 * conversation and the change. No backup, no change.
 */
final class CodeBackup
{
    public function __construct(private readonly AssistantContext $context) {}

    /**
     * @param  string  $path  from the project root
     * @param  string|null  $before  the content now (null: the change creates the file)
     * @param  string|null  $after  the content the change writes (null: it removes the file)
     * @param  array<string, mixed>  $extra  more for the manifest
     * @return string the backup's folder, from the project root
     *
     * @throws CodeBackupFailed when it can't be written: then don't change the file
     */
    public function before(string $tool, string $path, ?string $before, ?string $after, array $extra = []): string
    {
        $action = $before === null ? 'created' : ($after === null ? 'deleted' : 'changed');
        $user = $this->context->user ?? auth()->user();

        return app(CodeBackups::class)->backup($tool, [['path' => $path, 'action' => $action, 'before' => $before]], [
            // The admin who asked: the chat has no access token.
            ...($user instanceof Model ? ['user' => ['id' => $user->getKey(), 'email' => $user->getAttribute('email')]] : []),
            'via' => 'AI assistant',
            'conversation_id' => $this->context->conversationId,
            'request_id' => $this->context->requestId,
            ...$extra,
        ]);
    }
}
