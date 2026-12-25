<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use stdClass;
use Sunrice\Saas\Facades\Saas;
use Sunrice\Saas\Workspaces\Workspace;

/**
 * The credits of customers, exact with any number of requests at once. Before
 * a step the most it can cost is held, and afterwards the hold becomes what
 * was used. sunrice/saas only shows and compares the amount of a plan: what
 * is too much is refused here.
 *
 * Every write locks the row of the owner and then the row of the whole app,
 * always in that order, and in a short transaction. None of them is open
 * while a provider answers, so call these outside of a transaction.
 */
final class CreditLedger
{
    /** The amount in a plan. */
    public const AMOUNT = 'ai_credits';

    /** A hold that nobody settled by then counts as used: the process is gone, and the provider may have answered. */
    public const EXPIRES_AFTER_MINUTES = 15;

    /** The row of the whole app, among those of the owners. */
    private const APP = 0;

    private const REQUESTS = 'ai_customer_requests';

    private const USAGE = 'ai_customer_usage';

    /**
     * Holds this many credits for one step, on the account of who owns the
     * workspace now.
     *
     * @return int the hold, for settle()
     *
     * @throws OutOfCredits
     */
    public function hold(Conversation $conversation, int $credits): int
    {
        if ($credits < 1) {
            throw new InvalidArgumentException('A step costs at least 1 credit.');
        }
        CustomerSettings::refresh();
        $this->expire();
        $workspace = Workspace::query()->findOrFail($conversation->workspace_id);
        $owner = $workspace->owner_id;
        $month = self::month(now());
        $this->makeRows($owner, $month);

        return DB::transaction(function () use ($conversation, $workspace, $owner, $month, $credits): int {
            // Both before anything is read without a lock: what that shows is as old as the first of its kind.
            [$own, $all] = [$this->lock($owner, $month), $this->lock(self::APP, $month)];
            $limit = Saas::for($workspace->owner)->limit(self::AMOUNT); // Null is unlimited.
            if ($limit !== null && $own->used + $own->held + $credits > $limit) {
                throw new OutOfCredits(ofTheApp: false);
            }
            $ceiling = app(CustomerSettings::class)->ceiling ?? 0;
            if ($all->used + $all->held + $credits > $ceiling) {
                throw new OutOfCredits(ofTheApp: true);
            }
            DB::table(self::USAGE)->whereIn('id', [$own->id, $all->id])->increment('held', $credits);

            return DB::table(self::REQUESTS)->insertGetId([
                'conversation_id' => $conversation->id, 'user_id' => $conversation->user_id, 'owner_id' => $owner, 'workspace_id' => $workspace->id,
                'month' => $month, 'status' => 'held', 'held' => $credits, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }, 5);
    }

    /**
     * The hold becomes what the step really used, in the month it was held.
     * More than was held counts too.
     *
     * @param  string|null  $error  the class of what went wrong, never its message
     * @return bool false when it was settled before, or expired: then that counts
     */
    public function settle(int $hold, string $provider, string $model, int $tokensIn, int $tokensOut, int $fallbackIndex = 0, ?string $error = null): bool
    {
        return $this->close($hold, Credits::of($model, $tokensIn, $tokensOut), [
            'status' => 'settled', 'provider' => $provider, 'model' => $model, 'fallback_index' => $fallbackIndex, 'tokens_in' => $tokensIn, 'tokens_out' => $tokensOut,
            'cost' => Credits::cost($model, $tokensIn, $tokensOut), 'error' => $error,
        ]);
    }

    /** Holds of processes that are gone count as used. Also asked before each hold and by the daily cleanup. */
    public function expire(): void
    {
        $old = DB::table(self::REQUESTS)->where('status', 'held')->where('created_at', '<=', now()->subMinutes(self::EXPIRES_AFTER_MINUTES))->orderBy('id')->limit(100)->pluck('held', 'id');
        foreach ($old as $hold => $credits) {
            $this->close((int) $hold, (int) $credits, ['status' => 'expired']);
        }
    }

    /** What is used and held in the month that began then. */
    public function used(int $owner, CarbonInterface $since): int
    {
        $row = DB::table(self::USAGE)->where('owner_id', $owner)->where('month', self::month($since))->first(['used', 'held']);

        return $row === null ? 0 : (int) $row->used + (int) $row->held;
    }

    /** The calendar month where the business is, as sunrice/saas counts it. */
    public static function month(CarbonInterface $moment): string
    {
        return self::there($moment)->format('Y-m');
    }

    /** The day the next month begins there. */
    public static function renews(): CarbonImmutable
    {
        return self::there(now())->startOfMonth()->addMonth();
    }

    private static function there(CarbonInterface $moment): CarbonImmutable
    {
        $zone = config('sunrice-admin.timezone');

        return CarbonImmutable::instance($moment)->setTimezone(is_string($zone) && $zone !== '' ? $zone : now()->getTimezone());
    }

    /** @param  array<string, mixed>  $values */
    private function close(int $hold, int $credits, array $values): bool
    {
        $request = DB::table(self::REQUESTS)->where('id', $hold)->where('status', 'held')->first(['owner_id', 'month', 'held']);

        return $request !== null && DB::transaction(function () use ($hold, $credits, $values, $request): bool {
            $rows = [$this->lock((int) $request->owner_id, $request->month)->id, $this->lock(self::APP, $request->month)->id];
            // Once, whoever comes first: the process that held it, or one that found it too old.
            if (DB::table(self::REQUESTS)->where('id', $hold)->where('status', 'held')->update([...$values, 'credits' => $credits, 'updated_at' => now()]) !== 1) {
                return false;
            }
            DB::table(self::USAGE)->whereIn('id', $rows)->incrementEach(['used' => $credits, 'held' => -$request->held]);

            return true;
        }, 5);
    }

    /**
     * In a statement of its own, before the transaction that locks them: made
     * inside it, requests at the same time would wait for each other in a circle.
     * They still can here, when several make the first rows of a month: tried again.
     */
    private function makeRows(int $owner, string $month): void
    {
        $rows = array_map(fn (int $owner): array => ['owner_id' => $owner, 'month' => $month], [$owner, self::APP]);
        if (DB::table(self::USAGE)->where('month', $month)->whereIn('owner_id', [$owner, self::APP])->count() < 2) {
            DB::transaction(fn () => DB::table(self::USAGE)->insertOrIgnore($rows), 5);
        }
    }

    private function lock(int $owner, string $month): stdClass
    {
        $row = DB::table(self::USAGE)->where('owner_id', $owner)->where('month', $month)->lockForUpdate()->sole(['id', 'used', 'held']);
        $row->used = (int) $row->used;
        $row->held = (int) $row->held;

        return $row;
    }
}
