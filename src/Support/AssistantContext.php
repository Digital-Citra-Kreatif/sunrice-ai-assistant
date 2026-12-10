<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Support;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Sunrice\AiAssistant\Models\AssistantChange;

/**
 * The chat request being answered (one per HTTP request): the admin it
 * acts for, its log row, and the changes its tools made.
 */
final class AssistantContext
{
    public ?int $requestId = null;

    /** The reply language: "en" or "id". */
    public string $language = 'en';

    public ?string $conversationId = null;

    public ?Authorizable $user = null;

    /** @var list<AssistantChange> */
    public array $changes = [];

    /** @var list<array{name: string, input: mixed, ok: bool, write: bool, ms: int}> */
    public array $toolCalls = [];
}
