<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers\Chat;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use ReflectionMethod;
use Sunrice\AiAssistant\Customers\Conversation;
use Sunrice\Saas\Workspaces\Workspace;
use Throwable;

/**
 * One answer: the only one of its conversation, one of a few of its person
 * and of the owner of the workspace, and one of a few in the whole app, as
 * each keeps a PHP worker busy. So nobody can take all places of the app.
 * The locks are of the cache and last for one step. Each step renews them, so
 * those of a process that is gone are free again soon.
 */
final class Turn
{
    /** No step starts later than this. */
    public const MAX_SECONDS = 600;

    /** Tries for each message a minute that is allowed, counted before anything else is looked at. */
    private const TRIES = 6;

    /** Seconds that a step may take longer than the provider does: what a tool or a slow reader needs. */
    private const MARGIN = 60;

    /** While words come in, renewed only this often. */
    private const EVERY = 15;

    private int $renewed;

    /** @param  list<Lock>  $locks */
    private function __construct(private array $locks)
    {
        $this->renewed = now()->getTimestamp(); // After the last one was taken.
    }

    /**
     * All of its places or none. The place of the app is the last one, so
     * whoever is refused never stands in the way of others.
     *
     * @throws NotNow
     */
    public static function begin(Conversation $conversation): self
    {
        [$step, $whole] = [self::seconds(), self::MAX_SECONDS + self::seconds()];
        $owner = Workspace::query()->whereKey($conversation->workspace_id)->value('owner_id');
        $all = self::atOnce();
        $locks = [];
        try {
            $locks[] = self::place("answer:{$conversation->id}", 1, $step, $whole)
                ?? throw new NotNow('busy', __('An answer is still being written in this chat. Wait until it is done.'));
            $locks[] = self::place("person:{$conversation->user_id}", self::part('at_once_per_person', 2, $all), $step, $whole)
                ?? throw new NotNow('busy', __('Your answers in other chats are still being written. Wait until one is done.'));
            $message = $locks[] = self::count($conversation->user_id);
            $locks[] = self::place("owner:{$owner}", self::part('at_once_per_owner', 3, $all), $step, $whole)
                ?? throw new NotNow('busy', __('Others on the plan of this workspace are getting answers right now. Try again in a minute.'));
            $locks[] = self::place('place', $all, $step, $whole)
                ?? throw new NotNow('busy', __('It is busy right now. Try again in a minute.'), 503);
        } catch (Throwable $e) {
            (new self($locks))->end();

            throw $e;
        }

        return new self(array_values(array_filter($locks, fn (Lock $lock): bool => $lock !== $message))); // That one lasts its minute.
    }

    /**
     * Keeps all of its places for one more step. False when one of them was
     * lost, as something took longer than a step may: then somebody else can
     * have it, and this answer has to stop.
     */
    public function renew(): bool
    {
        $now = now()->getTimestamp();
        if ($now === $this->renewed) {
            return true; // MySQL says that nothing changed when the time is the same, as if it were lost.
        }
        foreach ($this->locks as $lock) {
            if (self::isRenewable($lock) && ! $lock->refresh(self::seconds())) {
                return false;
            }
        }
        $this->renewed = now()->getTimestamp();

        return true;
    }

    /** While a step runs. What is lost by then is noticed before the next one. */
    public function stay(): void
    {
        now()->getTimestamp() - $this->renewed < self::EVERY || $this->renew();
    }

    public function end(): void
    {
        foreach ($this->locks as $lock) {
            $lock->release();
        }
        $this->locks = [];
    }

    /**
     * Each message takes one of the places of its person, and keeps it for a
     * minute. A counter could be put back while others count: that is what
     * RateLimiter::hit() does when two begin at once.
     *
     * @throws NotNow
     */
    public static function count(int $user, string $what = 'message'): Lock
    {
        return self::place("{$what}:{$user}", self::perMinute(), 60) ?? throw self::tooFast();
    }

    /**
     * What bounds the work for someone who is refused and keeps trying. It is
     * asked for each try and has to be cheap, so it is a plain counter: that
     * it can miss one does no harm here.
     *
     * @throws NotNow
     */
    public static function try(int $user): void
    {
        RateLimiter::hit("ai-customers:try:{$user}", 60) <= self::TRIES * self::perMinute() || throw self::tooFast();
    }

    /** @param  int|null  $whole  how long instead when it can't be renewed */
    private static function place(string $of, int $places, int $seconds, ?int $whole = null): ?Lock
    {
        for ($place = 0; $place < $places; $place++) {
            $lock = Cache::lock("ai-customers:{$of}:{$place}", $seconds);
            if (! self::isRenewable($lock)) { // Then it has to last for the whole answer.
                $lock = Cache::lock("ai-customers:{$of}:{$place}", $whole ?? $seconds);
            }
            if ($lock->get()) {
                return $lock;
            }
        }

        return null;
    }

    private static function seconds(): int
    {
        return (int) config('ai-assistant.timeout', 90) + self::MARGIN;
    }

    /**
     * Those of the array, file, database, Redis, Memcached and DynamoDB
     * stores are. Any other one inherits a refresh() that only throws.
     *
     * @phpstan-assert-if-true \Illuminate\Cache\Lock $lock
     */
    private static function isRenewable(Lock $lock): bool
    {
        return method_exists($lock, 'refresh') && (new ReflectionMethod($lock, 'refresh'))->class !== \Illuminate\Cache\Lock::class;
    }

    /** Never all places of the app, unless it has only one. */
    private static function part(string $key, int $default, int $all): int
    {
        return max(1, min((int) config("ai-assistant.customers.{$key}", $default), $all - 1));
    }

    private static function atOnce(): int
    {
        return max(1, (int) config('ai-assistant.customers.at_once', 5));
    }

    private static function perMinute(): int
    {
        return max(1, (int) config('ai-assistant.customers.per_minute', 10));
    }

    private static function tooFast(): NotNow
    {
        return new NotNow('slow', __('You are sending messages too fast. Wait a minute.'), 429);
    }
}
