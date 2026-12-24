<?php

declare(strict_types=1);

namespace Workbench\App\Customers\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Sunrice\Saas\CustomerTool;
use Sunrice\Saas\Workspaces\EntityAbility;
use Workbench\App\Customers\SiteResource;

/** It doesn't say what it changes, so the assistant doesn't get it. */
#[Description('Archive a site.')]
final class ArchiveSite extends CustomerTool
{
    protected string $name = 'archive_site';

    public static function resource(): string
    {
        return SiteResource::class;
    }

    public static function ability(): EntityAbility
    {
        return EntityAbility::Update;
    }

    public function schema(JsonSchema $schema): array
    {
        return ['id' => $schema->integer()->required()];
    }

    protected function run(Request $request): Response
    {
        $site = $this->find($request->get('id'));
        $site->update(['name' => "Archive: {$site->getAttribute('name')}"]);

        return $this->json(['done' => true]);
    }
}
