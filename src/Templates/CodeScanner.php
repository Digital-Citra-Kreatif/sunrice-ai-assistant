<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Templates;

/**
 * Templates are code: Blade's {{ }} and directives run PHP. Before a
 * template the assistant wrote goes live, every PHP expression in it
 * ({{ }}, {!! !!}, directive arguments, component :attributes) is read
 * token by token and refused when it reaches past presentation: the
 * shell, files, the environment, the database, the container, other code
 * or HTTP calls. Plain HTML, loops, conditions, @include, components and
 * view variables pass.
 */
final class CodeScanner
{
    /** Functions a template has no business calling. */
    private const FUNCTIONS = [
        'exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'pcntl_exec', 'eval', 'assert', 'create_function',
        'call_user_func', 'call_user_func_array', 'forward_static_call', 'forward_static_call_array', 'array_map', 'array_filter', 'usort', 'array_walk',
        'file_get_contents', 'file_put_contents', 'fopen', 'fwrite', 'fread', 'file', 'readfile', 'unlink', 'rmdir', 'mkdir', 'rename',
        'copy', 'touch', 'chmod', 'chown', 'symlink', 'link', 'glob', 'scandir', 'opendir', 'tempnam', 'move_uploaded_file', 'parse_ini_file',
        'highlight_file', 'show_source', 'php_uname', 'phpinfo', 'getenv', 'putenv', 'ini_set', 'ini_get', 'set_include_path', 'dl',
        'env', 'config', 'base_path', 'app_path', 'storage_path', 'database_path', 'config_path', 'resource_path', 'lang_path',
        'app', 'resolve', 'dispatch', 'dispatch_sync', 'cache', 'session', 'cookie', 'bcrypt', 'encrypt', 'decrypt', 'logger', 'info', 'report',
        'unserialize', 'serialize', 'extract', 'parse_str', 'mail', 'header', 'setcookie', 'curl_init', 'curl_exec', 'fsockopen', 'stream_socket_client',
        'get_defined_vars', 'get_defined_constants', 'debug_backtrace', 'var_export', 'var_dump', 'print_r', 'dd', 'dump', 'ray', 'abort', 'redirect',
        'auth', 'str_rot13', 'base64_decode', 'gzinflate', 'gzuncompress', 'hex2bin', 'constant', 'class_exists', 'method_exists',
        'function_exists', 'get_class', 'invade', 'tap', 'with', 'value', 'rescue', 'retry', 'event', 'broadcast', 'policy', 'validator', 'factory',
    ];

    /** Static calls that only format values. */
    private const SAFE_CLASSES = ['str', 'arr', 'number', 'js', 'carbon', 'carbonimmutable', 'illuminate\\support\\str', 'illuminate\\support\\arr',
        'illuminate\\support\\number', 'illuminate\\support\\js', 'carbon\\carbon', 'illuminate\\support\\carbon'];

    /**
     * What's wrong with the expressions in $blade that aren't in the
     * trusted sources (the template it replaces, the theme's original):
     * the theme's own code is trusted; only what the assistant adds is
     * checked.
     *
     * @param  list<string|null>  $trusted
     * @return list<string> problems, empty when the template may go live
     */
    public function problems(string $blade, array $trusted = []): array
    {
        if (preg_match('/<\?(php\b|=)?/i', $blade) === 1 && ! $this->sameAsTrusted('/<\?(php\b|=)?/i', $blade, $trusted)) {
            return ['Raw PHP tags (<?php) aren\'t allowed in templates the assistant writes.'];
        }
        if (preg_match('/@(php|use|inject|eval)\b/i', $blade) === 1 && ! $this->sameAsTrusted('/@(php|use|inject|eval)\b/i', $blade, $trusted)) {
            return ['@php, @use and @inject aren\'t allowed in templates the assistant writes.'];
        }
        $known = [];
        foreach ($trusted as $source) {
            foreach ($source === null ? [] : $this->expressions($source) as $expression) {
                $known[self::normalize($expression)] = true;
            }
        }
        $problems = [];
        foreach ($this->expressions($blade) as $expression) {
            if (! isset($known[self::normalize($expression)])) {
                array_push($problems, ...$this->scan($expression));
            }
        }

        return array_values(array_unique($problems));
    }

    /**
     * The PHP expressions in a Blade template.
     *
     * @return list<string>
     */
    public function expressions(string $blade): array
    {
        $blade = (string) preg_replace(['/\{\{--.*?--\}\}/s', '/@verbatim.*?@endverbatim/s', '/@\{\{.*?\}\}/s'], '', $blade);
        $found = [];
        preg_match_all('/\{\{(.*?)\}\}|\{!!(.*?)!!\}/s', $blade, $matches, PREG_SET_ORDER);
        foreach ($matches as $match) {
            $found[] = trim(($match[1] ?? '') !== '' ? $match[1] : ($match[2] ?? ''));
        }
        // @directive( … ) with balanced parentheses.
        $offset = 0;
        while (preg_match('/(?<![\w@])@([a-zA-Z_]\w*)\s*\(/', $blade, $m, PREG_OFFSET_CAPTURE, $offset) === 1) {
            $start = $m[0][1] + strlen($m[0][0]);
            $depth = 1;
            $i = $start;
            $length = strlen($blade);
            $quote = null;
            for (; $i < $length && $depth > 0; $i++) {
                $c = $blade[$i];
                if ($quote !== null) {
                    if ($c === '\\') {
                        $i++;
                    } elseif ($c === $quote) {
                        $quote = null;
                    }

                    continue;
                }
                if ($c === '"' || $c === "'") {
                    $quote = $c;
                } elseif ($c === '(') {
                    $depth++;
                } elseif ($c === ')') {
                    $depth--;
                }
            }
            $found[] = substr($blade, $start, $i - $start - 1);
            $offset = $i;
        }
        // <x-component :attribute="expression">
        preg_match_all('/<x[-:][^>]*>/s', $blade, $tags);
        foreach ($tags[0] as $tag) {
            preg_match_all('/\s:{1,2}[\w.\-:]+="([^"]*)"/', $tag, $attributes);
            array_push($found, ...$attributes[1]);
        }

        return array_values(array_filter($found, fn (string $e) => trim($e) !== ''));
    }

    /** @return list<string> */
    public function scan(string $expression): array
    {
        $problems = [];
        $tokens = token_get_all('<?php '.$expression.';');
        $count = count($tokens);
        for ($i = 1; $i < $count; $i++) {
            $token = $tokens[$i];
            if (! is_array($token)) {
                if ($token === '`') {
                    $problems[] = 'Backticks (shell commands) aren\'t allowed.';
                }

                continue;
            }
            [$id, $text] = $token;
            if (in_array($id, [T_EVAL, T_INCLUDE, T_INCLUDE_ONCE, T_REQUIRE, T_REQUIRE_ONCE, T_EXIT, T_GLOBAL, T_HALT_COMPILER, T_NEW, T_FUNCTION, T_FN, T_STATIC, T_CLASS], true)) {
                $problems[] = "\"{$text}\" isn't allowed in a template.";

                continue;
            }
            if ($id === T_VARIABLE) {
                $name = strtolower($text);
                if (str_starts_with($name, '$_') || in_array($name, ['$globals', '$app', '$this'], true)) {
                    $problems[] = "{$text} isn't available to templates the assistant writes.";
                } elseif ($this->next($tokens, $i) === '(') {
                    $problems[] = 'Calling a variable as a function isn\'t allowed.';
                }

                continue;
            }
            if (in_array($id, [T_STRING, T_NAME_FULLY_QUALIFIED, T_NAME_QUALIFIED, T_NAME_RELATIVE], true)) {
                $after = $this->next($tokens, $i);
                $short = strtolower((string) last(explode('\\', ltrim((string) $text, '\\'))));
                if ($after === '::' && ! in_array(strtolower(ltrim((string) $text, '\\')), self::SAFE_CLASSES, true)) {
                    $problems[] = "Static calls ({$text}::) aren't allowed in a template.";
                } elseif ($after === '(' && ! $this->isMember($tokens, $i) && in_array($short, self::FUNCTIONS, true)) {
                    $problems[] = "{$short}() isn't allowed in a template.";
                }
                if ($this->isMember($tokens, $i) && in_array($short, ['getcontainer', 'make', 'makewith', 'call', 'query', 'delete', 'forcedelete', 'update', 'save', 'create', 'destroy', 'truncate', 'getconnection'], true)) {
                    $problems[] = "->{$text}() isn't allowed in a template.";
                }
            }
        }

        return $problems;
    }

    private static function normalize(string $expression): string
    {
        return (string) preg_replace('/\s+/', '', $expression);
    }

    /**
     * Whether the template has no more of these than a trusted source has (the theme's own @php blocks may stay).
     *
     * @param  list<string|null>  $trusted
     */
    private function sameAsTrusted(string $pattern, string $blade, array $trusted): bool
    {
        $count = preg_match_all($pattern, $blade);
        foreach ($trusted as $source) {
            if ($source !== null && preg_match_all($pattern, $source) >= $count) {
                // The blocks themselves must be the theme's: each one is in the trusted source.
                preg_match_all('/@php(.*?)@endphp|<\?php(.*?)\?>/s', $blade, $blocks);
                foreach ($blocks[0] as $block) {
                    if (! str_contains($source, $block)) {
                        return false;
                    }
                }

                return true;
            }
        }

        return false;
    }

    /** @param  array<int, mixed>  $tokens */
    private function next(array $tokens, int $i): ?string
    {
        for ($j = $i + 1, $n = count($tokens); $j < $n; $j++) {
            $t = $tokens[$j];
            if (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            return is_array($t) ? $t[1] : $t;
        }

        return null;
    }

    /**
     * Whether the name at $i is a method or property ($x->name, $x?->name).
     *
     * @param  array<int, mixed>  $tokens
     */
    private function isMember(array $tokens, int $i): bool
    {
        for ($j = $i - 1; $j >= 0; $j--) {
            $t = $tokens[$j];
            if (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT], true)) {
                continue;
            }

            return is_array($t) && in_array($t[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true);
        }

        return false;
    }
}
