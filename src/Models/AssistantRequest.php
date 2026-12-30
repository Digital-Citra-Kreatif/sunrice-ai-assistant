<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A logged chat request.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string|null $user_name
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string|null $conversation_id
 * @property string $status
 * @property string|null $provider
 * @property string|null $model
 * @property string|null $requested_model
 * @property int $fallback_index
 * @property string|null $prompt
 * @property string|null $response
 * @property array<int, array<string, mixed>>|null $tool_calls
 * @property string|null $error
 * @property int $tokens_in
 * @property int $tokens_out
 * @property int|null $latency_ms
 * @property bool $counts_toward_limits
 * @property Carbon $created_at
 */
class AssistantRequest extends Model
{
    public const OK = 'ok';

    public const ERROR = 'error';

    public const STOPPED = 'stopped';   // by the admin, or their page was closed

    public const REFUSED = 'refused';   // off-topic or a question about the code, server or secrets

    public const BLOCKED = 'blocked';   // switched off, or over a limit

    public const PENDING = 'pending';

    /** The error of a request that came while no AI provider has a key. */
    public const NO_PROVIDER = 'No provider with a key';

    protected $table = 'ai_assistant_requests';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['tool_calls' => 'array', 'tokens_in' => 'integer', 'tokens_out' => 'integer', 'fallback_index' => 'integer', 'latency_ms' => 'integer', 'counts_toward_limits' => 'boolean'];
    }

    /** Why there is no answer, or only a part of one, for staff; `error` has it for developers. */
    public function reason(): ?string
    {
        $error = (string) $this->error;

        return match ($this->status) {
            self::STOPPED => __('The person who asked stopped it or closed the page.'),
            self::REFUSED => str_ends_with($error, 'secrets') ? __('It was about code, the system or secrets.') : __('It wasn\'t about the store.'),
            // Already a sentence: what the person who asked was told.
            self::BLOCKED => $error === self::NO_PROVIDER ? __('The AI assistant isn\'t set up yet.') : $this->error,
            self::ERROR => match (Str::before($error, ':')) {
                'RateLimitedException', 'ProviderOverloadedException' => __('The AI provider was too busy.'),
                'InsufficientCreditsException' => __('The credit at the AI provider has run out.'),
                'InvalidApiKeyException' => __('The AI provider didn\'t accept the key of this site.'),
                'ProviderConnectionException', 'ConnectionException' => __('The AI provider couldn\'t be reached.'),
                default => __('Something went wrong while answering.'),
            },
            default => null,
        };
    }

    /** @return HasMany<AssistantChange, $this> */
    public function changes(): HasMany
    {
        return $this->hasMany(AssistantChange::class, 'request_id');
    }
}
