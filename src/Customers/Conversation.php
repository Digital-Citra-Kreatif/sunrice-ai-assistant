<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Whose a conversation is, and the workspace and chosen things it is held to.
 * None of that changes once it is there.
 *
 * @property string $id the id of laravel/ai's conversation, which has the messages
 * @property int $user_id
 * @property int $workspace_id
 * @property array<string, non-empty-list<int|string>>|null $things
 * @property Carbon|null $unreachable_since
 * @property Carbon|null $updated_at of its last message
 */
final class Conversation extends Model
{
    protected $table = 'ai_customer_conversations';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = ['user_id' => 'integer', 'workspace_id' => 'integer', 'things' => 'array', 'unreachable_since' => 'datetime'];
}
