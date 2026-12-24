<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Sunrice\Admin\Users\Impersonation;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chats, files and the log are for the person they belong to. Whoever uses
 * the panel as somebody else gets a page that says so, on every route.
 */
final class KeepChatsPrivate
{
    /**
     * @param  Closure(Request): Response  $next
     * @param  string  $page  which says so, in the bundle of the panel
     */
    public function handle(Request $request, Closure $next, string $page = 'AiAssistant/Private'): Response
    {
        // Impersonation came with sunrice/admin 0.8.22.
        if (! class_exists(Impersonation::class) || ! app(Impersonation::class)->active()) {
            return $next($request);
        }
        if ($request->expectsJson() || (! $request->isMethod('GET') && ! $request->header('X-Inertia'))) {
            return response()->json(['message' => __('Chats with the assistant are private.')], 403);
        }

        return Inertia::render($page)->toResponse($request)->setStatusCode(403);
    }
}
