<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Templates;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Illuminate\View\FileViewFinder;
use Sunrice\Admin\Ai\CodeBackups;
use Sunrice\AiAssistant\Permissions;
use Sunrice\AiAssistant\Tools\ToolRefusal;
use Symfony\Component\Process\Process;

/**
 * The theme's templates and stylesheets the assistant may touch: only
 * files in the configured folders of the app (the store's overrides of
 * its theme's and packages' views, and its stylesheets), never the app's
 * code, config, vendor, .env, routes or migrations. Paths are relative to
 * the app; anything that resolves outside a folder is refused.
 */
final class TemplateFiles
{
    public const TEMPLATE = 'template';

    public const STYLESHEET = 'stylesheet';

    /** Names no path may contain, whatever the folders say. */
    private const FORBIDDEN = ['/.env', '/vendor/', '/config/', '/routes/', '/database/', '/app/', '/bootstrap/', '/storage/', '/.git', '/node_modules/'];

    /** @return list<string> absolute folders */
    public function roots(string $kind): array
    {
        $roots = (array) config($kind === self::TEMPLATE ? 'ai-assistant.templates.roots' : 'ai-assistant.styles.roots', []);

        return array_values(array_map(fn (string $root): string => rtrim(base_path(trim($root, '/')), '/'), array_filter($roots, 'is_string')));
    }

    /**
     * The app-relative path, checked: in a folder for its kind, the right
     * extension, no "..", no link out.
     *
     * @throws ToolRefusal
     */
    public function check(string $kind, string $path): string
    {
        $path = ltrim(str_replace('\\', '/', trim($path)), '/');
        $extension = $kind === self::TEMPLATE ? '.blade.php' : '.css';
        if ($path === '' || str_contains($path, '..') || str_contains($path, "\0") || preg_match('#//|^~|:#', $path) === 1) {
            throw new ToolRefusal('That path isn\'t allowed.');
        }
        if (! str_ends_with($path, $extension)) {
            throw new ToolRefusal("Only {$extension} files can be changed here.");
        }
        $absolute = base_path($path);
        $inRoot = false;
        foreach ($this->roots($kind) as $root) {
            if (str_starts_with($absolute, $root.'/')) {
                $relative = substr($absolute, strlen(base_path()) + 1);
                // A forbidden name below the folder (resources/views/vendor is a folder of overrides, so it's allowed there).
                $below = '/'.substr($absolute, strlen($root) + 1);
                foreach (self::FORBIDDEN as $forbidden) {
                    if (str_contains($below, $forbidden) && ! ($forbidden === '/vendor/' && str_starts_with($relative, 'resources/views/vendor/'))) {
                        throw new ToolRefusal('That path isn\'t allowed.');
                    }
                }
                $inRoot = true;
                break;
            }
        }
        foreach ((array) config('ai-assistant.templates.deny', []) as $deny) {
            if (is_string($deny) && str_starts_with($path, trim($deny, '/').'/')) {
                $inRoot = false;
            }
        }
        if (! $inRoot) {
            throw new ToolRefusal($kind === self::TEMPLATE
                ? 'Templates can only be written in the store\'s theme folders: '.implode(', ', (array) config('ai-assistant.templates.roots')).'.'
                : 'Stylesheets can only be written in: '.implode(', ', (array) config('ai-assistant.styles.roots')).'.');
        }
        // A link anywhere on the way could lead out of the folder.
        $real = realpath(dirname($absolute));
        $probe = dirname($absolute);
        while ($real === false && $probe !== base_path() && $probe !== '/') {
            $probe = dirname($probe);
            $real = realpath($probe);
            if (is_link($probe)) {
                throw new ToolRefusal('That path isn\'t allowed.');
            }
        }
        $inside = false;
        foreach ($this->roots($kind) as $root) {
            $rootReal = realpath($root) ?: $root;
            if ($real !== false && ($real === $rootReal || str_starts_with($real.'/', $rootReal.'/') || str_starts_with($rootReal.'/', $real.'/'))) {
                $inside = true;
            }
        }
        if (! $inside || is_link($absolute)) {
            throw new ToolRefusal('That path isn\'t allowed.');
        }

        return $path;
    }

    /** The current content, or null when there's no such file. */
    public function read(string $path): ?string
    {
        $absolute = base_path($path);

        return is_file($absolute) ? (string) file_get_contents($absolute) : null;
    }

    /**
     * Every file the assistant may change, by kind.
     *
     * @return list<string> app-relative paths
     */
    public function files(string $kind): array
    {
        $extension = $kind === self::TEMPLATE ? '.blade.php' : '.css';
        $files = [];
        foreach ($this->roots($kind) as $root) {
            if (! is_dir($root)) {
                continue;
            }
            foreach (File::allFiles($root) as $file) {
                $relative = substr($file->getPathname(), strlen(base_path()) + 1);
                if (str_ends_with($relative, $extension)) {
                    try {
                        $files[] = $this->check($kind, $relative);
                    } catch (ToolRefusal) {
                    }
                }
            }
        }
        sort($files);

        return array_values(array_unique($files));
    }

    /**
     * Where an override of a view lives in the app: "commerce::partials.buy"
     * → resources/views/vendor/commerce/partials/buy.blade.php,
     * "cms.collections.products.show" → resources/views/cms/collections/products/show.blade.php.
     */
    public function overridePath(string $view): string
    {
        $view = trim($view);
        if (preg_match('/^([\w\-]+::)?[\w\-]+(\.[\w\-]+)*$/', $view) !== 1) {
            throw new ToolRefusal('Give a view name like "commerce::partials.buy" or "cms.collections.products.show".');
        }
        if (str_contains($view, '::')) {
            [$namespace, $name] = explode('::', $view, 2);

            return 'resources/views/vendor/'.$namespace.'/'.str_replace('.', '/', $name).'.blade.php';
        }

        return 'resources/views/'.str_replace('.', '/', $view).'.blade.php';
    }

    /**
     * A view's source as the site uses it now (the store's override, or the
     * theme's or package's original), for a view in a readable namespace.
     *
     * @return array{view: string, source: string, override: bool, path: string}
     */
    public function viewSource(string $view): array
    {
        $override = $this->overridePath($view);
        $namespace = str_contains($view, '::') ? explode('::', $view, 2)[0] : null;
        if ($namespace !== null && ! in_array($namespace, (array) config('ai-assistant.templates.readable_namespaces', []), true)) {
            throw new ToolRefusal("Templates of \"{$namespace}\" can't be read.");
        }
        /** @var FileViewFinder $finder */
        $finder = View::getFinder();
        $finder->flush();
        try {
            $file = $finder->find($view);
        } catch (\InvalidArgumentException) {
            throw new ToolRefusal('No such view.');
        }
        if (! str_ends_with($file, '.blade.php')) {
            throw new ToolRefusal('Only Blade templates can be read.');
        }
        $real = (string) realpath($file);
        // Only views: the app's resources/views, or a package's or theme's views folder.
        if (! str_contains($real, '/resources/views/') || str_contains($real, '/.env')) {
            throw new ToolRefusal('That view can\'t be read.');
        }
        $isOverride = $real === realpath(base_path($override));

        return ['view' => $view, 'source' => (string) file_get_contents($real), 'override' => $isOverride, 'path' => $override];
    }

    /**
     * Checks a template before it goes live: size, what its PHP reaches
     * for (CodeScanner, the theme's own code trusted), that it compiles,
     * and that PHP accepts the compiled result.
     *
     * @param  list<string|null>  $trusted
     *
     * @throws ToolRefusal
     */
    public function validateTemplate(string $content, array $trusted = []): void
    {
        $max = (int) config('ai-assistant.templates.max_kb', 256) * 1024;
        if (strlen($content) > $max) {
            throw new ToolRefusal('The template is too large.');
        }
        $problems = app(CodeScanner::class)->problems($content, $trusted);
        if ($problems !== []) {
            throw new ToolRefusal('Not saved: '.implode(' ', array_slice($problems, 0, 5)).' Templates the assistant writes may only present data the page already has.');
        }
        try {
            $php = Blade::compileString($content);
        } catch (\Throwable $e) {
            throw new ToolRefusal('Not saved: the template doesn\'t compile ('.$e->getMessage().').');
        }
        $lint = $this->lint($php);
        if ($lint !== null) {
            throw new ToolRefusal('Not saved: the compiled template has a PHP error ('.$lint.'). Check the Blade syntax: matching @if/@endif, @foreach/@endforeach, quotes and brackets.');
        }
    }

    /** @throws ToolRefusal */
    public function validateStylesheet(string $content): void
    {
        $max = (int) config('ai-assistant.styles.max_kb', 512) * 1024;
        if (strlen($content) > $max) {
            throw new ToolRefusal('The stylesheet is too large.');
        }
        if (preg_match('/<\/?(script|style)|<\?|expression\s*\(|javascript:|behavior\s*:|-moz-binding/i', $content) === 1) {
            throw new ToolRefusal('Not saved: stylesheets may hold CSS only (no scripts, expression(), javascript: URLs or bindings).');
        }
        if (preg_match('/@import\s+(url\()?\s*["\']?\s*(https?:)?\/\//i', $content) === 1) {
            throw new ToolRefusal('Not saved: importing stylesheets from other sites isn\'t allowed.');
        }
        $depth = 0;
        $clean = (string) preg_replace(['#/\*.*?\*/#s', '/"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\'\\\\]|\\\\.)*\'/s'], '', $content);
        foreach (str_split($clean) as $char) {
            $depth += $char === '{' ? 1 : ($char === '}' ? -1 : 0);
            if ($depth < 0) {
                break;
            }
        }
        if ($depth !== 0) {
            throw new ToolRefusal('Not saved: the stylesheet\'s braces { } don\'t match.');
        }
    }

    /** PHP's syntax check of compiled code; the error, or null when fine. */
    public function lint(string $php): ?string
    {
        $file = tempnam(sys_get_temp_dir(), 'aia-lint-');
        if ($file === false) {
            return null;
        }
        try {
            file_put_contents($file, $php);
            $process = new Process([PHP_BINARY, '-n', '-l', $file]);
            $process->setTimeout(20);
            $process->run();
            if ($process->isSuccessful()) {
                return null;
            }
            $output = trim($process->getOutput().' '.$process->getErrorOutput());
            $output = (string) preg_replace('/\s+in\s+\S+\s+on line/', ' on line', $output);

            return mb_substr((string) preg_replace('/Errors parsing.*$/s', '', $output), 0, 300);
        } finally {
            @unlink($file);
        }
    }

    /** Writes the file (null: removes the file the assistant had created), atomically. */
    public function put(string $path, ?string $content): void
    {
        $absolute = base_path($path);
        if ($content === null) {
            if (is_file($absolute)) {
                unlink($absolute);
            }
        } else {
            File::ensureDirectoryExists(dirname($absolute));
            $temp = $absolute.'.aia-'.bin2hex(random_bytes(4));
            file_put_contents($temp, $content);
            rename($temp, $absolute);
        }
        $this->refresh($path);
    }

    /** After a file changed on disk: the view finder, OPcache, the compiled Blade and the page cache forget the old version. */
    public function refresh(string $path): void
    {
        $absolute = base_path($path);
        clearstatcache(true, $absolute);
        View::getFinder()->flush();
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($absolute, true);
        }
        // Blade recompiles only when the source is newer than the compiled
        // copy; two writes in the same second would keep serving the old one.
        if (str_ends_with($path, '.blade.php')) {
            $compiled = app('blade.compiler')->getCompiledPath($absolute);
            if (is_file($compiled)) {
                @unlink($compiled);
                if (function_exists('opcache_invalidate')) {
                    @opcache_invalidate($compiled, true);
                }
            }
        }
        $this->clearPageCache();
    }

    /**
     * Lets Sunrice's code_backups tool put the assistant's backed-up
     * templates and stylesheets back: in these folders, for admins who
     * may change the layout with the assistant, checked first.
     */
    public function restorable(CodeBackups $backups): void
    {
        foreach ([self::TEMPLATE, self::STYLESHEET] as $kind) {
            foreach ($this->roots($kind) as $root) {
                $backups->restorable(
                    $root,
                    fn (Authorizable $user): bool => $user->can(Permissions::USE) && $user->can(Permissions::LAYOUT),
                    $kind === self::TEMPLATE ? $this->syntaxError(...) : $this->stylesheetError(...),
                    function (string $relative): void {
                        $this->refresh($relative);
                    },
                );
            }
        }
    }

    /** A template's Blade or PHP syntax error, or null. */
    public function syntaxError(string $blade): ?string
    {
        try {
            return $this->lint(Blade::compileString($blade));
        } catch (\Throwable $e) {
            return $e->getMessage();
        }
    }

    /** Why a stylesheet can't be saved, or null. */
    public function stylesheetError(string $css): ?string
    {
        try {
            $this->validateStylesheet($css);

            return null;
        } catch (ToolRefusal $e) {
            return $e->getMessage();
        }
    }

    /** Pages cached whole (spatie/laravel-responsecache) would hide the change. */
    public function clearPageCache(): void
    {
        $facade = 'Spatie\\ResponseCache\\Facades\\ResponseCache';
        if (class_exists($facade) && app()->bound('responsecache')) {
            try {
                $facade::clear();
            } catch (\Throwable) {
            }
        }
    }
}
