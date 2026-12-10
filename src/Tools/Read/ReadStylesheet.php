<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools\Read;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Sunrice\AiAssistant\Templates\TemplateFiles;
use Sunrice\AiAssistant\Tools\AssistantTool;
use Sunrice\AiAssistant\Tools\ToolRefusal;

final class ReadStylesheet extends AssistantTool
{
    public function name(): string
    {
        return 'read_stylesheet';
    }

    public function description(): string
    {
        return 'One of the store\'s stylesheets (list_templates lists them).';
    }

    protected function parameters(JsonSchema $schema): array
    {
        return ['path' => $schema->string()->required()];
    }

    protected function maxOutputChars(): ?int
    {
        return null;
    }

    /** @return array<string, mixed> */
    protected function run(Request $request): array
    {
        $files = app(TemplateFiles::class);
        $path = $files->check(TemplateFiles::STYLESHEET, $request->string('path')->toString());
        $css = $files->read($path) ?? throw new ToolRefusal('There\'s no such stylesheet yet; write_stylesheet can create it.');

        return ['path' => $path, 'css' => strlen($css) > 120000 ? substr($css, 0, 120000)."\n/* … cut */" : $css];
    }
}
