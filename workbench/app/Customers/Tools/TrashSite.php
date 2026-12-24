<?php

declare(strict_types=1);

namespace Workbench\App\Customers\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Sunrice\AiAssistant\Customers\Changes\Change;
use Sunrice\AiAssistant\Customers\Changes\DescribesChange;
use Sunrice\Saas\CustomerTool;
use Sunrice\Saas\Workspaces\EntityAbility;
use Workbench\App\Customers\SiteResource;

#[Description('Move a site to the trash.')]
final class TrashSite extends CustomerTool implements DescribesChange
{
    protected string $name = 'trash_site';

    public static function resource(): string
    {
        return SiteResource::class;
    }

    public static function ability(): EntityAbility
    {
        return EntityAbility::Delete;
    }

    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->required()];
    }

    public function describe(Request $request): Change
    {
        return Change::of(__('Move this site to the trash?'), $this->find($request->get('id')));
    }

    protected function run(Request $request): Response
    {
        $this->find($request->get('id'))->delete();

        return $this->json(['done' => true]);
    }
}
