<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Templates;

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Facade;
use Sunrice\Admin\Panel;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Loads site pages as a signed-out visitor, inside this request, after a
 * template or stylesheet changed: a page answering 500 (or throwing)
 * means the change broke it. The admin's session is put back afterwards.
 */
class PageCheck
{
    /**
     * @param  list<string>  $paths
     * @return array<string, string> path => what went wrong, for the pages that broke
     */
    public function broken(array $paths): array
    {
        $broken = [];
        foreach (array_unique($paths) as $path) {
            $error = $this->check($path);
            if ($error !== null) {
                $broken[$path] = $error;
            }
        }

        return $broken;
    }

    /** What went wrong rendering the page, or null when it rendered. */
    public function check(string $path): ?string
    {
        $path = '/'.ltrim((string) parse_url($path, PHP_URL_PATH), '/');
        $panel = app(Panel::class);
        $admin = '/'.trim($panel->getPath(), '/');
        if ($path === $admin || str_starts_with($path, $admin.'/') || str_starts_with($path, '/_')) {
            return null;
        }
        $guard = $panel->getGuard();
        $user = auth($guard)->user();
        $original = app('request');
        $sessionDriver = config('session.driver');
        $locale = app()->getLocale();
        config(['session.driver' => 'array']);
        app('auth')->forgetGuards();
        try {
            $root = config('app.url');
            $response = app(Kernel::class)->handle(Request::create((is_string($root) ? rtrim($root, '/') : '').$path, 'GET'));
        } catch (Throwable $e) {
            return mb_substr($e->getMessage(), 0, 300);
        } finally {
            config(['session.driver' => $sessionDriver]);
            app()->setLocale($locale);
            app('auth')->forgetGuards();
            app()->instance('request', $original);
            Facade::clearResolvedInstance('request');
            if ($user !== null) {
                auth($guard)->setUser($user);
                Auth::shouldUse($guard);
            }
        }
        $exception = data_get($response, 'exception');
        if ($response->getStatusCode() >= 500 || ($exception instanceof Throwable && ! $exception instanceof HttpExceptionInterface)) {
            $message = $exception instanceof Throwable ? $exception->getMessage() : 'HTTP '.$response->getStatusCode();

            return mb_substr((string) preg_replace('#(/[\w.\-]+)+/#', '', $message), 0, 300);
        }

        return null;
    }
}
