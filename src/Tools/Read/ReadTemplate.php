<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools\Read;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Sunrice\AiAssistant\Templates\TemplateFiles;
use Sunrice\AiAssistant\Tools\AssistantTool;
use Sunrice\AiAssistant\Tools\ToolRefusal;

final class ReadTemplate extends AssistantTool
{
    public function name(): string
    {
        return 'read_template';
    }

    public function description(): string
    {
        return 'A storefront template\'s Blade source as the site uses it now, by view name ("commerce::partials.buy", "cms.collections.products.show") or by a path from list_templates; and whether the store already overrides it.';
    }

    protected function parameters(JsonSchema $schema): array
    {
        return [
            'view' => $schema->string()->description('A view name.'),
            'path' => $schema->string()->description('Or a path from list_templates.'),
        ];
    }

    protected function maxOutputChars(): ?int
    {
        return null;
    }

    /** @return array<string, mixed> */
    protected function run(Request $request): array
    {
        $files = app(TemplateFiles::class);
        $view = $request->string('view')->toString();
        if ($view !== '') {
            return $files->viewSource($view);
        }
        $path = $files->check(TemplateFiles::TEMPLATE, $request->string('path')->toString());
        $source = $files->read($path) ?? throw new ToolRefusal('There\'s no such template.');

        return ['path' => $path, 'source' => $source, 'override' => true];
    }
}
