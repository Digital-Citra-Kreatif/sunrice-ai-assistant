<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Agent;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasMiddleware;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Promptable;
use Stringable;
use Sunrice\AiAssistant\Attachments\AttachmentParts;
use Sunrice\AiAssistant\Tools\AssistantTool;

/**
 * The store assistant: answers the admin's questions about the store and
 * changes it with the whitelisted tools, as that admin.
 */
class StoreAssistant implements Agent, Conversational, HasMiddleware, HasTools
{
    use Promptable;
    use RemembersConversations;

    /**
     * @param  list<AssistantTool>  $tools
     * @param  array<string, string>  $providers  laravel/ai failover list: provider alias => model
     */
    public function __construct(
        protected Authorizable $user,
        protected array $tools = [],
        protected array $providers = [],
        protected ?string $locale = null,
    ) {}

    /** @return list<object> per step: the attached files (sent once, then only named) */
    public function middleware(): array
    {
        $this->attachmentParts ??= new AttachmentParts($this->user instanceof Authenticatable ? (string) $this->user->getAuthIdentifier() : '');

        return [$this->attachmentParts];
    }

    private ?AttachmentParts $attachmentParts = null;

    public function instructions(): Stringable|string
    {
        return app(Instructions::class)->for($this->user, $this->tools, $this->locale);
    }

    /** @return list<AssistantTool> */
    public function tools(): iterable
    {
        return $this->tools;
    }

    /** @return array<string, string> */
    public function provider(): array
    {
        return $this->providers;
    }

    public function maxTokens(): int
    {
        return (int) config('ai-assistant.limits.max_tokens_per_reply', 4000);
    }

    public function maxSteps(): int
    {
        return (int) config('ai-assistant.max_steps', 12);
    }

    public function timeout(): int
    {
        return (int) config('ai-assistant.timeout', 90);
    }

    protected function maxConversationMessages(): int
    {
        return 20;
    }
}
