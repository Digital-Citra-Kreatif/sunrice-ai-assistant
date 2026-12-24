<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers\Changes;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A change that the assistant asked for and its person decides on. All of it
 * was written by the server, and the browser only ever names its id.
 *
 * @property string $id
 * @property string $conversation_id
 * @property int $user_id
 * @property int $workspace_id
 * @property array<string, non-empty-list<int|string>>|null $things
 * @property string $tool
 * @property array<string, mixed> $arguments
 * @property string $fingerprint of the record and the values as the card showed them
 * @property array{question: string, workspace: string, record: string|null, id: int|string|null, values: list<array{label: string, old: string|null, new: string|null}>} $shown
 * @property Status $status
 * @property string|null $said why it was refused
 * @property string|null $message_id the answer it belongs to
 * @property Carbon $expires_at
 * @property Carbon $updated_at
 */
final class Card extends Model
{
    public const MINUTES = 30;

    /** A change that takes longer than this has most likely lost its process. */
    private const RUNS_SECONDS = 120;

    protected $table = 'ai_customer_confirmations';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = ['user_id' => 'integer', 'workspace_id' => 'integer', 'things' => 'array', 'arguments' => 'array', 'shown' => 'array', 'status' => Status::class, 'expires_at' => 'datetime'];

    public function now(): Status
    {
        return match (true) {
            $this->status === Status::Waiting && ! $this->expires_at->isFuture() => Status::Expired,
            $this->status === Status::Running && $this->updated_at->lt(now()->subSeconds(self::RUNS_SECONDS)) => Status::Unknown,
            default => $this->status,
        };
    }

    /**
     * For the page.
     *
     * @return array<string, mixed>
     */
    public function toCard(): array
    {
        $plain = fn (?string $text): ?array => $text === null ? null : PlainText::of($text);

        return [
            'id' => $this->id,
            'status' => $this->now()->value,
            'question' => PlainText::of($this->shown['question']),
            'workspace' => PlainText::of($this->shown['workspace']),
            'record' => $plain($this->shown['record']),
            'values' => array_map(fn (array $value): array => ['label' => PlainText::of($value['label'])['text'], 'old' => $plain($value['old']), 'new' => $plain($value['new'])], $this->shown['values']),
            'isNew' => $this->shown['record'] === null,
            'said' => $this->said === null ? null : PlainText::of($this->said)['text'],
            'seconds' => (int) max(0, now()->diffInSeconds($this->expires_at)), // Left to decide. Not a time: the clock of the browser can be wrong.
        ];
    }

    /**
     * For the model: what it asked for and what became of it, without the values.
     *
     * @return array<string, string|null>
     */
    public function toModel(): array
    {
        return array_filter(['change' => $this->tool, 'record' => $this->shown['record'] === null ? null : PlainText::of($this->shown['record'])['text'], 'outcome' => $this->now()->toModel(),
            'reason' => $this->said === null ? null : PlainText::of($this->said)['text']]);
    }
}
