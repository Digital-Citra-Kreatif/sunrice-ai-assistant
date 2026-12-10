<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools\Write;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;
use Sunrice\AiAssistant\Templates\TemplateFiles;
use Sunrice\AiAssistant\Tools\ToolRefusal;

final class WriteTemplate extends FileWriteTool
{
    public function name(): string
    {
        return 'write_template';
    }

    protected function kind(): string
    {
        return TemplateFiles::TEMPLATE;
    }

    public function description(): string
    {
        return 'Change how a storefront page looks by writing a Blade template in the store\'s theme folders (never app code). Give "view" (a view name from read_template, e.g. "commerce::partials.buy": its override is written in the store\'s folder) or "path" (one of list_templates). Send the whole template: start from read_template\'s source and change only what\'s needed. Use only data the template already has; no PHP blocks, no static calls but Str/Arr/Number. It is checked, and the old version comes straight back if a page breaks. Give "check_path" (e.g. "/products/sofa") to also check that page.';
    }

    protected function parameters(JsonSchema $schema): array
    {
        return [
            'view' => $schema->string()->description('The view to override, e.g. "commerce::partials.buy".'),
            'path' => $schema->string()->description('Or the template\'s path, from list_templates.'),
            'content' => $schema->string()->description('The whole new template.')->required(),
            'check_path' => $schema->string()->description('A page of the site that uses it, to check after saving, e.g. "/products/sofa".'),
        ];
    }

    /** @return array<string, mixed> */
    protected function run(Request $request): array
    {
        $files = app(TemplateFiles::class);
        $view = $request->string('view')->toString();
        $path = $request->string('path')->toString();
        $trusted = [];
        if ($view !== '') {
            $path = $files->overridePath($view);
            try {
                // The theme's or package's original: its own code is trusted.
                $trusted[] = $files->viewSource($view)['source'];
            } catch (ToolRefusal) {
            }
        } elseif ($path === '') {
            throw new ToolRefusal('Give the view or the path.');
        }
        $check = $request->string('check_path')->toString();

        return $this->write($path, $this->content($request), $trusted, $check !== '' ? $check : null, $view !== '' ? $view : $path);
    }
}
