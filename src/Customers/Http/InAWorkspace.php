<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers\Http;

use Closure;
use Illuminate\Http\Request;
use Sunrice\AiAssistant\Customers\AiCustomers;
use Sunrice\Saas\Workspaces\Workspace;
use Symfony\Component\HttpFoundation\Response;

/** Nothing of the assistant is there for someone who is in no workspace at all. */
final class InAWorkspace
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(AiCustomers::hasChatTables() && Workspace::query()->accessibleTo($request->user())->exists(), 404);

        return $next($request);
    }
}
