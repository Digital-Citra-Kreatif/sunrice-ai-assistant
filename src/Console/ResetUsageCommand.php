<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Sunrice\Admin\Panel;
use Sunrice\AiAssistant\Models\AssistantRequest;
use Sunrice\AiAssistant\Support\PanelTime;

/**
 * Lets an admin start again today (or this month): their requests stay in
 * the log, but no longer count against the limits or usage totals.
 */
final class ResetUsageCommand extends Command
{
    protected $signature = 'ai-assistant:reset-usage {user : The admin\'s email or id} {--month : This month\'s requests too, not only today\'s}';

    protected $description = 'Stop counting an admin\'s AI assistant requests of today (or this month) against the limits';

    public function handle(): int
    {
        $given = (string) $this->argument('user');
        /** @var class-string<Model> $model */
        $model = app(Panel::class)->getUserModel();
        $user = $model::query()->where('email', $given)->first() ?? (ctype_digit($given) ? $model::query()->find((int) $given) : null);
        if ($user === null) {
            $this->error("No admin has the email or id \"{$given}\".");

            return self::FAILURE;
        }
        $since = $this->option('month') ? PanelTime::startOfMonth() : PanelTime::startOfDay();
        $count = AssistantRequest::query()->where('user_id', $user->getKey())->where('created_at', '>=', $since)
            ->where('counts_toward_limits', true)->update(['counts_toward_limits' => false]);
        $this->info("{$count} request(s) since ".PanelTime::of($since)->toDateString().' no longer count against the limits for '.(string) ($user->getAttribute('email') ?? $user->getKey()).'.');

        return self::SUCCESS;
    }
}
