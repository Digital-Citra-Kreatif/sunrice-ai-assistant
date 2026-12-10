<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Limits;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\RateLimiter;
use Sunrice\AiAssistant\Models\AssistantRequest;

/**
 * The kill switch and the spending limits: requests per minute per admin,
 * tokens and estimated cost per admin per day, and per store per month.
 * Each request is counted from the log when it's checked.
 */
final class UsageLimiter
{
    /** Why the request may not run, in the admin's language; null when it may. */
    public function blocked(Authenticatable $user, string $language = 'en'): ?string
    {
        $id = $language === 'id';
        if (! (bool) config('ai-assistant.enabled', true)) {
            return $id ? 'Asisten AI sedang dimatikan oleh pemilik toko.' : 'The AI assistant is switched off for this store.';
        }
        $perMinute = (int) config('ai-assistant.limits.per_minute', 10);
        if ($perMinute > 0 && RateLimiter::tooManyAttempts($this->key($user), $perMinute)) {
            $seconds = RateLimiter::availableIn($this->key($user));

            return $id ? "Terlalu banyak permintaan. Coba lagi dalam {$seconds} detik." : "Too many requests. Try again in {$seconds} seconds.";
        }
        $usage = $this->usage($user);
        $limits = $usage['limits'];
        if ($limits['user_daily_tokens'] !== null && $usage['today']['tokens'] >= $limits['user_daily_tokens']) {
            return $id ? 'Batas token harian Anda untuk asisten AI sudah habis. Coba lagi besok.' : 'You\'ve reached your daily token limit for the AI assistant. Try again tomorrow.';
        }
        if ($limits['user_daily_cost'] !== null && $usage['today']['cost'] >= $limits['user_daily_cost']) {
            return $id ? 'Batas biaya harian Anda untuk asisten AI sudah tercapai. Coba lagi besok.' : 'You\'ve reached your daily spending limit for the AI assistant. Try again tomorrow.';
        }
        if ($limits['monthly_tokens'] !== null && $usage['month']['tokens'] >= $limits['monthly_tokens']) {
            return $id ? 'Batas token bulanan toko untuk asisten AI sudah habis. Hubungi pemilik toko.' : 'The store\'s monthly token limit for the AI assistant has been reached. Ask the store owner.';
        }
        if ($limits['monthly_cost'] !== null && $usage['month']['cost'] >= $limits['monthly_cost']) {
            return $id ? 'Batas biaya bulanan toko untuk asisten AI sudah tercapai. Hubungi pemilik toko.' : 'The store\'s monthly spending limit for the AI assistant has been reached. Ask the store owner.';
        }

        return null;
    }

    public function hit(Authenticatable $user): void
    {
        RateLimiter::hit($this->key($user), 60);
    }

    /**
     * This admin's use today, the store's this month, and the limits.
     *
     * @return array{today: array{tokens: int, cost: float, requests: int}, month: array{tokens: int, cost: float, requests: int},
     *     limits: array{user_daily_tokens: int|null, user_daily_cost: float|null, monthly_tokens: int|null, monthly_cost: float|null, per_minute: int, max_tokens_per_reply: int}}
     */
    public function usage(Authenticatable $user): array
    {
        // Requests set aside with ai-assistant:reset-usage stay in the log but don't count.
        $today = AssistantRequest::query()->where('user_id', $user->getAuthIdentifier())->where('created_at', '>=', now()->startOfDay())->where('counts_toward_limits', true);
        $month = AssistantRequest::query()->where('created_at', '>=', now()->startOfMonth())->where('counts_toward_limits', true);

        return [
            'today' => $this->sum($today),
            'month' => $this->sum($month),
            'limits' => [
                'user_daily_tokens' => self::int(config('ai-assistant.limits.user_daily_tokens')),
                'user_daily_cost' => self::float(config('ai-assistant.limits.user_daily_cost')),
                'monthly_tokens' => self::int(config('ai-assistant.limits.monthly_tokens')),
                'monthly_cost' => self::float(config('ai-assistant.limits.monthly_cost')),
                'per_minute' => (int) config('ai-assistant.limits.per_minute', 10),
                'max_tokens_per_reply' => (int) config('ai-assistant.limits.max_tokens_per_reply', 4000),
            ],
        ];
    }

    /**
     * @param  Builder<AssistantRequest>  $query
     * @return array{tokens: int, cost: float, requests: int}
     */
    private function sum($query): array
    {
        $row = $query->selectRaw('COALESCE(SUM(tokens_in + tokens_out), 0) as tokens, COALESCE(SUM(cost), 0) as cost, COUNT(*) as requests')->first();

        return ['tokens' => (int) ($row->tokens ?? 0), 'cost' => round((float) ($row->cost ?? 0), 6), 'requests' => (int) ($row->requests ?? 0)];
    }

    private function key(Authenticatable $user): string
    {
        return 'ai-assistant:'.$user->getAuthIdentifier();
    }

    private static function int(mixed $value): ?int
    {
        return $value === null || $value === '' || (is_string($value) && strtolower($value) === 'null') ? null : (int) $value;
    }

    private static function float(mixed $value): ?float
    {
        return $value === null || $value === '' || (is_string($value) && strtolower($value) === 'null') ? null : (float) $value;
    }
}
