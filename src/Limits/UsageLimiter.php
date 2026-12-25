<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Limits;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\RateLimiter;
use Sunrice\AiAssistant\Models\AssistantRequest;
use Sunrice\AiAssistant\Settings\AssistantSettings;
use Sunrice\AiAssistant\Support\PanelTime;

/**
 * The switch and the usage limits: requests per minute per admin,
 * tokens per admin per day, and per store per month.
 * Each request is counted from the log when it's checked.
 */
final class UsageLimiter
{
    /** Why the request may not run, in the admin's language; null when it may. */
    public function blocked(Authenticatable $user, string $language = 'en'): ?string
    {
        $id = $language === 'id';
        if (! AssistantSettings::isOn()) {
            return $id ? 'Asisten AI sedang nonaktif.' : 'The AI assistant is switched off for this store.';
        }
        $perMinute = (int) config('ai-assistant.limits.per_minute', 10);
        if ($perMinute > 0 && RateLimiter::tooManyAttempts($this->key($user), $perMinute)) {
            $seconds = RateLimiter::availableIn($this->key($user));

            return $id ? "Terlalu banyak permintaan. Coba lagi dalam {$seconds} detik." : "Too many requests. Try again in {$seconds} seconds.";
        }

        return $this->tokenBlock($user, $language);
    }

    /** A second check after a paid topic decision must not count another request. */
    public function tokenBlock(Authenticatable $user, string $language): ?string
    {
        $id = $language === 'id';
        $usage = $this->usage($user);
        $limits = $usage['limits'];
        if ($limits['user_daily_tokens'] !== null && $usage['today']['tokens'] >= $limits['user_daily_tokens']) {
            return $id ? 'Jatah token harian Anda untuk asisten AI sudah habis. Coba lagi besok.' : 'You\'ve reached your daily token limit for the AI assistant. Try again tomorrow.';
        }
        if ($limits['monthly_tokens'] !== null && $usage['month']['tokens'] >= $limits['monthly_tokens']) {
            return $id ? 'Jatah token toko untuk asisten AI bulan ini sudah habis. Hubungi pemilik toko.' : 'The store\'s monthly token limit for the AI assistant has been reached. Ask the store owner.';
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
     * @return array{today: array{tokens: int, requests: int}, month: array{tokens: int, requests: int},
     *     limits: array{user_daily_tokens: int|null, monthly_tokens: int|null, per_minute: int, max_tokens_per_reply: int}}
     */
    public function usage(Authenticatable $user): array
    {
        // Requests set aside with ai-assistant:reset-usage stay in the log but don't count.
        $today = AssistantRequest::query()->where('user_id', $user->getAuthIdentifier())->where('created_at', '>=', PanelTime::startOfDay())->where('counts_toward_limits', true);
        $month = AssistantRequest::query()->where('created_at', '>=', PanelTime::startOfMonth())->where('counts_toward_limits', true);

        return [
            'today' => $this->sum($today),
            'month' => $this->sum($month),
            'limits' => [
                'user_daily_tokens' => self::int(config('ai-assistant.limits.user_daily_tokens')),
                'monthly_tokens' => self::int(config('ai-assistant.limits.monthly_tokens')),
                'per_minute' => (int) config('ai-assistant.limits.per_minute', 10),
                'max_tokens_per_reply' => (int) config('ai-assistant.limits.max_tokens_per_reply', 4000),
            ],
        ];
    }

    /**
     * @param  Builder<AssistantRequest>  $query
     * @return array{tokens: int, requests: int}
     */
    private function sum($query): array
    {
        $row = $query->selectRaw('COALESCE(SUM(tokens_in + tokens_out), 0) as tokens, COUNT(*) as requests')->first();

        return ['tokens' => (int) ($row->tokens ?? 0), 'requests' => (int) ($row->requests ?? 0)];
    }

    private function key(Authenticatable $user): string
    {
        return 'ai-assistant:'.$user->getAuthIdentifier();
    }

    private static function int(mixed $value): ?int
    {
        return $value === null || $value === '' || (is_string($value) && strtolower($value) === 'null') ? null : (int) $value;
    }
}
