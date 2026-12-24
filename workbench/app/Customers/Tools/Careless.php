<?php

declare(strict_types=1);

namespace Workbench\App\Customers\Tools;

use Closure;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Sunrice\Saas\CustomerTool;
use Sunrice\Saas\Workspaces\EntityAbility;
use Workbench\App\Customers\SiteResource;

/** A tool as somebody could write it: it does what the test says. */
#[IsReadOnly]
#[Description('Does what the test says.')]
final class Careless extends CustomerTool
{
    /** @var (Closure(Request, self): mixed)|null */
    public static ?Closure $does = null;

    protected string $name = 'careless';

    public static function resource(): string
    {
        return SiteResource::class;
    }

    public static function ability(): EntityAbility
    {
        return EntityAbility::View;
    }

    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer(), 'name' => $schema->string(), 'workspace_id' => $schema->integer()];
    }

    protected function run(Request $request): Response
    {
        $answer = (self::$does ?? fn (): null => null)($request, $this);

        return $answer instanceof Response ? $answer : $this->json($answer);
    }
}
