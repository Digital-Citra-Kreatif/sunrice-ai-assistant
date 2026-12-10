<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools\Read;

use Laravel\Ai\Tools\Request;
use Sunrice\AiAssistant\Templates\TemplateFiles;
use Sunrice\AiAssistant\Tools\AssistantTool;

final class ListTemplates extends AssistantTool
{
    public function name(): string
    {
        return 'list_templates';
    }

    public function description(): string
    {
        return 'The store\'s own template overrides and stylesheets the assistant may change, and the folders they may be written in.';
    }

    /** @return array<string, mixed> */
    protected function run(Request $request): array
    {
        $files = app(TemplateFiles::class);

        return [
            'templates' => $files->files(TemplateFiles::TEMPLATE),
            'template_folders' => array_values((array) config('ai-assistant.templates.roots')),
            'stylesheets' => $files->files(TemplateFiles::STYLESHEET),
            'stylesheet_folders' => array_values((array) config('ai-assistant.styles.roots')),
            'readable_view_namespaces' => array_values((array) config('ai-assistant.templates.readable_namespaces')),
            'how' => 'read_template with a view name ("commerce::partials.buy", "cms.collections.products.show") gives the source the site uses now; write_template with the same view writes the store\'s override.',
        ];
    }
}
