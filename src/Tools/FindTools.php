<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Sunrice\AiAssistant\Agent\Instructions;

/**
 * Loads more tools: the assistant starts each request with a small core
 * set (ToolCatalog) and this. From the next step on, the tools it found
 * are sent with the request too (ToolLoading), for the rest of the
 * conversation. It only ever finds tools this admin may use.
 */
final class FindTools extends AssistantTool
{
    public const NAME = 'find_tools';

    /** @param  list<AssistantTool>  $tools  the admin's tools */
    public function __construct(private readonly array $tools = []) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function description(): string
    {
        return 'Load more tools (you start with few; use before saying you can\'t). groups: products (prices, stock, vouchers, flash sales, pricing rules), orders (payments, refunds, customers, shipping, sales), content (pages, posts, menus, globals, SEO, translations, revisions, trash), media (library, uploads, attached files), design (templates, stylesheets), settings (store/panel settings, modules, records, activity, docs), other. Or search words.';
    }

    protected function parameters(JsonSchema $schema): array
    {
        return [
            'groups' => $schema->array()->items($schema->string()->enum(app(ToolCatalog::class)->groups())),
            'search' => $schema->string()->description('Words to match tool names'),
        ];
    }

    /**
     * The tools a call with these arguments loads.
     *
     * @param  array<string, mixed>  $arguments
     * @return list<string>
     */
    public function found(array $arguments): array
    {
        $groups = array_values(array_filter((array) ($arguments['groups'] ?? []), 'is_string'));
        $search = is_string($arguments['search'] ?? null) ? $arguments['search'] : null;
        $available = [];
        foreach ($this->tools as $tool) {
            if ($tool->name() !== self::NAME) {
                $available[$tool->name()] = $tool->description();
            }
        }

        return app(ToolCatalog::class)->find($groups, $search, $available);
    }

    protected function maxOutputChars(): ?int
    {
        return null;
    }

    /** @return array<string, mixed> */
    protected function run(Request $request): array
    {
        $names = $this->found($request->all());
        if ($names === []) {
            return ['loaded' => [], 'note' => 'Nothing matched. Try a group: '.implode(', ', app(ToolCatalog::class)->groups()).'.'];
        }
        $loaded = [];
        foreach ($this->tools as $tool) {
            if (in_array($tool->name(), $names, true)) {
                $loaded[] = $tool->name();
            }
        }

        return [
            'loaded' => $loaded,
            'how' => app(Instructions::class)->guideFor($loaded),
            'note' => 'These tools are available from now on.',
        ];
    }
}
