<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Agent;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Ai\Attributes\RepairToolCalls;
use Laravel\Ai\Concerns\RemembersConversations;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\Conversational;
use Laravel\Ai\Contracts\HasMiddleware;
use Laravel\Ai\Contracts\HasTools;
use Laravel\Ai\Promptable;
use Stringable;
use Sunrice\AiAssistant\Attachments\AttachmentParts;
use Sunrice\AiAssistant\Tools\AssistantTool;
use Sunrice\AiAssistant\Tools\FindTools;

/**
 * The store assistant: answers the admin's questions about the store and
 * changes it with the whitelisted tools, as that admin. Each step sends
 * only some of them (ToolLoading): a call to one not sent yet gets the
 * names it may use, and find_tools loads the rest.
 */
#[RepairToolCalls]
class StoreAssistant implements Agent, Conversational, HasMiddleware, HasTools
{
    use Promptable;
    use RemembersConversations;

    /** Earlier messages that go along. */
    public const HISTORY = 20;

    /**
     * @param  list<AssistantTool>  $tools
     * @param  array<string, string>  $providers  laravel/ai failover list: provider alias => model
     */
    public function __construct(
        protected Authorizable $user,
        protected array $tools = [],
        protected array $providers = [],
        protected ?string $locale = null,
        protected ?AnswerSteps $steps = null,
    ) {}

    /** @return list<object> per step: its use, the attached files (sent once, then only named), and the tools loaded so far */
    public function middleware(): array
    {
        $this->attachmentParts ??= new AttachmentParts($this->user instanceof Authenticatable ? (string) $this->user->getAuthIdentifier() : '');

        // The use last: it sees the step as it is sent.
        return [$this->attachmentParts, new ToolLoading($this->finder()), ...($this->steps !== null ? [$this->steps] : [])];
    }

    private ?AttachmentParts $attachmentParts = null;

    private ?FindTools $finder = null;

    private function finder(): FindTools
    {
        return $this->finder ??= new FindTools($this->tools);
    }

    public function instructions(): Stringable|string
    {
        return app(Instructions::class)->for($this->user, $this->tools, $this->locale);
    }

    /** @return list<AssistantTool> every tool this admin may use; ToolLoading picks which go out each step */
    public function tools(): iterable
    {
        return [$this->finder(), ...$this->tools];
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
        return self::HISTORY;
    }
}
