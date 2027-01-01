<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers\Http;

use Closure;
use Illuminate\Http\Request;
use Sunrice\AiAssistant\Customers\AiCustomers;
use Sunrice\AiAssistant\Customers\Chat\Turn;
use Sunrice\Saas\Workspaces\Workspace;
use Symfony\Component\HttpFoundation\Response;

/** Nothing of the assistant is there for someone who is in no workspace at all. */
final class InAWorkspace
{
    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless(Workspace::query()->accessibleTo($user)->exists(), 404);
        if ($request->routeIs('*.assistant.chats.answer')) {
            Turn::try((int) $user?->getAuthIdentifier()); // Before even checking the assistant tables.
        }
        abort_unless(AiCustomers::hasChatTables(), 404);

        return $next($request);
    }
}
