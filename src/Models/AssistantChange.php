<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Models;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Sunrice\AiAssistant\Permissions;

/**
 * A change the assistant made, with what undo puts back.
 *
 * @property int $id
 * @property int|null $request_id
 * @property string|null $conversation_id
 * @property int|null $user_id
 * @property string $area
 * @property string $kind
 * @property string $tool
 * @property string|null $subject
 * @property string $label
 * @property array<string, mixed>|null $before
 * @property array<string, mixed>|null $after
 * @property string|null $snapshot
 * @property Carbon|null $reverted_at
 * @property int|null $reverted_by
 * @property Carbon $created_at
 */
class AssistantChange extends Model
{
    protected $table = 'ai_assistant_changes';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array', 'reverted_at' => 'datetime'];
    }

    /** @return BelongsTo<AssistantRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(AssistantRequest::class, 'request_id');
    }

    /** Their own change, or anyone's for those who may see the log. */
    public function visibleTo(Authenticatable&Authorizable $user): bool
    {
        return ($this->user_id !== null && (string) $this->user_id === (string) $user->getAuthIdentifier()) || $user->can(Permissions::LOGS);
    }

    /** @return array<string, mixed> What the chat's change card shows. */
    public function card(): array
    {
        return [
            'id' => $this->id,
            'area' => $this->area,
            'kind' => $this->kind,
            'label' => $this->label,
            'subject' => $this->subject,
            'before' => $this->before,
            'after' => $this->after,
            'reverted' => $this->reverted_at !== null,
            'reverted_at' => $this->reverted_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }

    /** @return array<string, mixed>|null */
    public function snapshotData(): ?array
    {
        $data = $this->snapshot === null ? null : json_decode($this->snapshot, true);

        return is_array($data) ? $data : null;
    }
}
