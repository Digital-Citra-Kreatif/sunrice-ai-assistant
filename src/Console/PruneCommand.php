<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Console;

use Illuminate\Console\Command;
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
        $this->info("Pruned {$requests} request(s) and {$changes} change record(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
