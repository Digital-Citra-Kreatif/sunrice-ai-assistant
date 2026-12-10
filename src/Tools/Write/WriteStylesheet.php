<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools\Write;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Sunrice\AiAssistant\Templates\TemplateFiles;

final class WriteStylesheet extends FileWriteTool
{
    public function name(): string
    {
        return 'write_stylesheet';
    }

    protected function kind(): string
    {
        return TemplateFiles::STYLESHEET;
    }

    public function description(): string
    {
        return 'Change the store\'s styles: write a CSS file in the store\'s stylesheet folders (list_templates shows them and the files there; read_stylesheet reads one). Send the whole file. CSS only.';
    }

    protected function parameters(JsonSchema $schema): array
    {
        return [
            'path' => $schema->string()->description('The stylesheet, e.g. "public/commerce-theme/commerce.css".')->required(),
            'content' => $schema->string()->description('The whole new stylesheet.')->required(),
        ];
    }

    /** @return array<string, mixed> */
    protected function run(Request $request): array
    {
        $path = $request->string('path')->toString();

        return $this->write($path, $this->content($request), [], null, $path);
    }
}
