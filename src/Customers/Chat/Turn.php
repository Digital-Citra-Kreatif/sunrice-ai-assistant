<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers\Chat;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Sunrice\AiAssistant\Customers\Conversation;

/**
 * One answer: the only one of its conversation, and one of a few in the whole
 * app, as each keeps a PHP worker busy. The locks are of the cache and end by
 * themselves when the process is gone.
 */
final class Turn
{
    /** No step starts later than this. */
    public const MAX_SECONDS = 600;

    /** @param  list<Lock>  $locks */
    private function __construct(private array $locks) {}

    /** @throws NotNow */
    public static function begin(Conversation $conversation): self
    {
        $seconds = self::MAX_SECONDS + (int) config('ai-assistant.timeout', 90) + 60;
        $own = Cache::lock("ai-customers:answer:{$conversation->id}", $seconds);
        $own->get() || throw new NotNow('busy', __('An answer is still being written in this chat. Wait until it is done.'));
        for ($place = 0; $place < max(1, (int) config('ai-assistant.customers.at_once', 5)); $place++) {
            $lock = Cache::lock("ai-customers:place:{$place}", $seconds);
            if ($lock->get()) {
                return new self([$own, $lock]);
            }
        }
        $own->release();

        throw new NotNow('busy', __('It is busy right now. Try again in a minute.'), 503);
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
    public static function count(int $user, string $what = 'message'): void
    {
        for ($place = 0; $place < max(1, (int) config('ai-assistant.customers.per_minute', 10)); $place++) {
            if (Cache::lock("ai-customers:{$what}:{$user}:{$place}", 60)->get()) {
                return;
            }
        }

        throw new NotNow('slow', __('You are sending messages too fast. Wait a minute.'), 429);
    }
}
