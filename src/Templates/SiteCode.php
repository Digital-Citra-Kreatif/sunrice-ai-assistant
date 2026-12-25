<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Templates;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Sunrice\Admin\Ai\CodeBackups;
use Sunrice\Admin\Ai\Tools\GetSettings;
use Sunrice\Admin\Resources\Forms\Code;
use Sunrice\Cms\Support\Templates;

/**
 * What a change adds to the site that runs for its visitors: code in a Code
 * field of the settings, and in a template or stylesheet a script, a frame,
 * an inline event handler or an address outside the site. The admin confirms
 * it first. Only what the current version doesn't have counts, and what is
 * hard to tell counts too: one question too many does no harm.
 */
final class SiteCode
{
    /** What runs or loads something, or can write such a thing into the page. */
    private const RUNS = [
        '/<script\b.*?(?:<\/script\s*>|\z)/is',
        '/<(?:iframe|frame|object|embed|applet|base)\b[^>]*>?/i',
        '/(?:(?<![\w\-$>.])on[a-z]+|\s(?:x-|@)[\w:.\-]+)\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', // Also as Alpine writes it: x-on:click, @click.
        '/(?:j\s*a\s*v\s*a|v\s*b)\s*s\s*c\s*r\s*i\s*p\s*t\s*:[^"\'>]*/i',
        // Blade that names a tag or an attribute, or prints without escaping: anything can come out of it.
        '/<[\w:\-]*(?:\{\{|\{!!|@\w)[^>]*>?/',
        '/\{\{(?:(?!\}\}).)*\}\}[\w:\-]*\s*=/s',
        '/\{!!(?!\s*\$\w+(?:\??->\w+)*\s*!!\}).*?(?:!!\}|\z)/s',
        '/\w*HtmlString\b.*?(?:\}\}|\n|\z)/s',
        '/<\?=.*?(?:\?>|\z)|\b(?:echo|print|printf)\b\s*[("\'$][^;]*/is',
    ];

    /** With a scheme or without one (//), as lenient as browsers are. */
    private const ADDRESS = '/(?:(?:https?|wss?|ftp):[\\\\\/]*|[\\\\\/]{2})(?<host>[^\s"\'<>()\\\\\/?#;,]+)[^\s"\'<>()]*/i';

    /** Of Blade, HTML and CSS. In CSS one that is never closed ends the search: then none after it is. */
    private const COMMENTS = ['/\{\{--.*?(?:--\}\}|\z)|<!--.*?(?:-->|\z)/s', '/\/\*.*?(?:\*\/|\z(*COMMIT)(*FAIL))/s'];

    /**
     * What a tool of Sunrice would put on the site. Null when it adds
     * nothing of the kind, or when the tool is going to refuse it.
     *
     * @param  array<string, mixed>  $arguments
     * @return list<array{name: string, code: string, new: list<string>}>|null
     */
    public function of(string $tool, array $arguments, ?Authorizable $user): ?array
    {
        return match ($tool) {
            'update_settings' => $this->inSettings($arguments, $user),
            'cms_write_template' => $this->inCmsTemplate($arguments),
            default => null,
        };
    }

    /**
     * What a file would add, compared with the versions it replaces.
     *
     * @param  list<string|null>  $current
     * @return list<array{name: string, code: string, new: list<string>}>|null
     */
    public function inFile(string $path, string $content, array $current): ?array
    {
        $new = $this->added($content, implode("\n", array_filter($current, is_string(...))));

        return $new === [] ? null : [['name' => $path, 'code' => $content, 'new' => $new]];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return list<array{name: string, code: string, new: list<string>}>|null
     */
    private function inSettings(array $arguments, ?Authorizable $user): ?array
    {
        $section = GetSettings::section($arguments['section'] ?? null);
        $values = $arguments['values'] ?? null;
        if ($section === null || $user === null || ! $section->allows($user) || ! is_array($values)) {
            return null;
        }
        $current = CodeBackups::settingsInput($section);
        $found = [];
        foreach ($section->fields() as $field) {
            $code = $values[$field->name] ?? null;
            if ($field instanceof Code && is_scalar($code) && trim((string) $code) !== '' && (string) $code !== ($current[$field->name] ?? '')) {
                $found[] = ['name' => $section->label().': '.$field->getLabel(), 'code' => (string) $code, 'new' => []];
            }
        }

        return $found === [] ? null : $found;
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return list<array{name: string, code: string, new: list<string>}>|null
     */
    private function inCmsTemplate(array $arguments): ?array
    {
        [$path, $content] = [$arguments['path'] ?? null, $arguments['content'] ?? null];
        $file = is_string($path) ? Templates::path($path) : null;
        if ($file === null || ! is_string($content) || ($arguments['delete'] ?? false) === true || Templates::syntaxError($content) !== null) {
            return null;
        }

        return $this->inFile((string) $path, $content, [is_file($file) ? (string) file_get_contents($file) : null]);
    }

    /** @return list<string> */
    private function added(string $content, string $current): array
    {
        // A comment that stays a comment is nothing new. One that is opened is.
        foreach (self::COMMENTS as $comment) {
            preg_match_all($comment, $current, $found);
            $content = str_replace(array_unique($found[0]), '', $content);
            $current = (string) preg_replace($comment, '', $current);
        }

        // As it is written, and as a browser reads it.
        return array_values(array_unique([
            ...array_diff($this->parts($content), $this->parts($current)),
            ...array_diff($this->parts(self::decoded($content)), $this->parts(self::decoded($current))),
        ]));
    }

    /** @return list<string> the parts of a file that run, or that point outside the site */
    private function parts(string $content): array
    {
        $parts = [];
        foreach (self::RUNS as $pattern) {
            // What can't be searched is new as a whole.
            array_push($parts, ...preg_match_all($pattern, $content, $found) === false ? [$content] : $found[0]);
        }
        preg_match_all(self::ADDRESS, $content, $addresses, PREG_SET_ORDER);
        $own = [parse_url((string) config('app.url'), PHP_URL_HOST), request()->getHost(), 'www.w3.org']; // The last one only names a kind of XML, as in <svg xmlns="…">.
        foreach ($addresses as $address) {
            in_array(strtolower((string) preg_replace('/:\d+$/', '', $address['host'])), $own, true) || $parts[] = $address[0];
        }

        return array_map(fn (string $part): string => trim((string) preg_replace('/\s+/', ' ', $part)), $parts);
    }

    /** Characters written as &#…; in HTML or \… in CSS, put as themselves. */
    private static function decoded(string $content): string
    {
        $character = fn (string $code, int $base): string => (string) mb_chr((int) base_convert($code, $base, 10));
        $content = preg_replace_callback('/&#(?:x([0-9a-f]{1,6})|(\d{1,7}));?/i', fn (array $of): string => isset($of[2]) ? $character($of[2], 10) : $character($of[1], 16), $content) ?? $content;
        $content = preg_replace_callback('/\\\\([0-9a-f]{2,6})\s?/i', fn (array $of): string => $character($of[1], 16), $content) ?? $content;

        return html_entity_decode($content, ENT_QUOTES | ENT_HTML5);
    }
}
