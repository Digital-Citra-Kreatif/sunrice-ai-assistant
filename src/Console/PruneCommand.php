<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Console;

use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use Sunrice\AiAssistant\Agent\StoreAssistant;
use Sunrice\AiAssistant\Attachments\Attachment;
use Sunrice\AiAssistant\Customers\Cleanup;
use Sunrice\AiAssistant\Models\AssistantChange;
use Sunrice\AiAssistant\Models\AssistantRequest;
use Sunrice\AiAssistant\Tools\ConfirmationGate;

/**
 * Deletes what is older than its retention, daily: the request log with its
 * undo records (ai-assistant.log.keep_days), and chats with their files
 * (ai-assistant.chats.keep_days, null by default: chats are kept). What
 * customers wrote has rules of its own (Customers\Cleanup).
 */
final class PruneCommand extends Command
{
    protected $signature = 'ai-assistant:prune {--days= : Keep the request log this many days (default: ai-assistant.log.keep_days)}';

    protected $description = 'Delete AI assistant log entries, and chats when a retention is set, older than their retention period';

    public function handle(ConfirmationGate $gate, Cleanup $customers): int
    {
        $log = $this->option('days') ?? config('ai-assistant.log.keep_days');
        $this->pruneLog($log === null || $log === '' ? null : now()->subDays(max(1, (int) $log)));
        $chats = config('ai-assistant.chats.keep_days');
        $this->pruneChats(is_numeric($chats) && (int) $chats >= 1 ? now()->subDays((int) $chats) : null);
        $deleted = $customers->run();
        $deleted === 0 || $this->info("Deleted {$deleted} conversation(s) of customers.");
        $this->deleteLooseFiles();
        $gate->prune();

        return self::SUCCESS;
    }

    private function pruneLog(?CarbonInterface $before): void
    {
        if ($before === null) {
            $this->info('The request log is kept (ai-assistant.log.keep_days is off).');

            return;
        }
        $changes = AssistantChange::query()->where('created_at', '<', $before)->delete();
        $requests = 0;
        AssistantRequest::query()->where('created_at', '<', $before)->select('id')->chunkById(1000, function ($rows) use (&$requests): void {
            $requests += AssistantRequest::query()->whereIn('id', $rows->pluck('id'))->delete();
        });
        $this->info("Deleted {$requests} request(s) and {$changes} change record(s) from before {$before->toDateString()}.");
    }

    private function pruneChats(?CarbonInterface $before): void
    {
        if ($before === null) {
            $this->info('Chats are kept (ai-assistant.chats.keep_days is off).');

            return;
        }
        // The app's own agents may use laravel/ai's tables too: only chats that are the assistant's alone.
        $chats = 0;
        Conversation::query()->where('updated_at', '<', $before)
            ->whereHas('messages', fn (Builder $messages) => $messages->where('agent', StoreAssistant::class))
            ->whereDoesntHave('messages', fn (Builder $messages) => $messages->where('agent', '!=', StoreAssistant::class))
            ->select('id')->chunkById(500, function ($rows) use ($before, &$chats): void {
                foreach ($rows as $row) {
                    $chats += (int) DB::transaction(fn (): bool => $this->deleteChat((string) $row->getKey(), $before));
                }
            });
        $this->info("Deleted {$chats} chat(s) without a message since {$before->toDateString()}, with their files.");
    }

    private function deleteChat(string $id, CarbonInterface $before): bool
    {
        // Not when a message came in since.
        if (Conversation::query()->whereKey($id)->where('updated_at', '<', $before)->delete() !== 1) {
            return false;
        }
        ConversationMessage::query()->where('conversation_id', $id)->delete();
        // In no chat any more: deleteLooseFiles() takes them, today or, if this run stops here, tomorrow.
        Attachment::query()->where('conversation_id', $id)->update(['conversation_id' => null]);

        return true;
    }

    /** Files in no chat: of a deleted chat, or picked in the composer over a day ago and never sent. */
    private function deleteLooseFiles(): void
    {
        Attachment::query()->whereNull('conversation_id')->where('created_at', '<', now()->subDay())->chunkById(500, function ($files): void {
            foreach ($files as $file) {
                Storage::disk($file->disk)->delete($file->path);
                $file->delete();
            }
        });
    }
}
