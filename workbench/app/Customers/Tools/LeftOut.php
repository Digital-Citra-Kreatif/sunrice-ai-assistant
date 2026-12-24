<?php

declare(strict_types=1);

namespace Workbench\App\Customers\Tools;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Sunrice\Saas\CustomerTool;
use Sunrice\Saas\Workspaces\EntityAbility;
use Workbench\App\Customers\SiteResource;

#[IsReadOnly]
#[Description('A tool the assistant does not get.')]
final class LeftOut extends CustomerTool
{
    protected string $name = 'left_out';

    public static function resource(): string
    {
        return SiteResource::class;
    }

    public static function ability(): EntityAbility
    {
        return EntityAbility::View;
    }

    protected function run(Request $request): Response
    {
        return $this->json($this->records(fn (Builder $sites) => $sites->orderBy('id')->limit(50))
            ->map(fn (Model $site): array => $site->only(['id', 'name', 'workspace_id'])));
    }
}
