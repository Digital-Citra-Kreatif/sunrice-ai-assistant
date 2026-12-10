<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Sunrice\AiAssistant\Attachments\Attachment;
use Sunrice\AiAssistant\Models\AssistantChange;
use Sunrice\AiAssistant\Models\AssistantRequest;

/** Deletes request log rows (and their undo records) older than ai-assistant.log.keep_days. Scheduled daily. */
final class PruneCommand extends Command
{
    protected $signature = 'ai-assistant:prune {--days= : Keep this many days (default: ai-assistant.log.keep_days)}';

    protected $description = 'Delete AI assistant request log entries older than the retention period';

    public function handle(): int
    {
        $days = $this->option('days') ?? config('ai-assistant.log.keep_days');
        if ($days === null || $days === '') {
            $this->info('Retention is off (ai-assistant.log.keep_days is null): nothing pruned.');

            return self::SUCCESS;
        }
        $days = max(1, (int) $days);
        $before = now()->subDays($days);
        $changes = AssistantChange::query()->where('created_at', '<', $before)->delete();
        $requests = 0;
        AssistantRequest::query()->where('created_at', '<', $before)->select('id')->chunkById(1000, function ($rows) use (&$requests): void {
            $requests += AssistantRequest::query()->whereIn('id', $rows->pluck('id'))->delete();
        });
        // Chat attachments: with their chat's log, and files never sent after a day.
        $files = 0;
        Attachment::query()->where(fn ($q) => $q->where('created_at', '<', $before)->orWhere(fn ($q) => $q->whereNull('conversation_id')->where('created_at', '<', now()->subDay())))
            ->chunkById(500, function ($rows) use (&$files): void {
                foreach ($rows as $file) {
                    Storage::disk($file->disk)->delete($file->path);
                    $file->delete();
                    $files++;
                }
            });
        $this->info("Pruned {$requests} request(s), {$changes} change record(s) and {$files} attachment(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
