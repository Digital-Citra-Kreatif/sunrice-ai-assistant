<?php

declare(strict_types=1);

namespace Workbench\App\Customers\Tools;

use Closure;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Sunrice\AiAssistant\Customers\Changes\Change;
use Sunrice\AiAssistant\Customers\Changes\DescribesChange;
use Sunrice\Saas\CustomerTool;
use Sunrice\Saas\Workspaces\EntityAbility;
use Workbench\App\Customers\Site;
use Workbench\App\Customers\SiteResource;

#[Description('Rename a site.')]
final class RenameSite extends CustomerTool implements DescribesChange
{
    /** @var (Closure(Site): mixed)|null what a test wants to happen once it is written */
    public static ?Closure $then = null;

    /** @var (Closure(Site, string): Change)|null what a test lets it say instead */
    public static ?Closure $says = null;

    /** @var (Closure(mixed): mixed)|null what a test lets it do with the id, before it looks for the site */
    public static ?Closure $first = null;

    protected string $name = 'rename_site';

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
        return ['id' => $schema->integer()->required(), 'name' => $schema->string()->required()];
    }

    public function describe(Request $request): Change
    {
        self::$first === null || (self::$first)($request->get('id'));
        $site = $this->find($request->get('id'));

        $name = $this->values($request)['name'];

        return self::$says !== null ? (self::$says)($site, $name) : Change::of(__('Rename this site?'), $site)->value(__('Name'), $site->name, $name);
    }

    protected function run(Request $request): Response
    {
        $site = $this->find($request->get('id'));
        $site->update($this->values($request));
        $more = self::$then === null ? null : (self::$then)($site);

        return $this->json(['name' => $site->name, ...is_array($more) ? $more : []]);
    }

    /** @return array{name: string} */
    private function values(Request $request): array
    {
        return $request->validate(['name' => ['required', 'string', 'max:255']]);
    }
}
