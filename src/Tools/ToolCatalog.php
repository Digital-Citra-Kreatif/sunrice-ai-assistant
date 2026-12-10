<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools;

/**
 * Which tools go out with every request and which wait until the model
 * asks for them. Sending all ~75 tools' definitions each step cost
 * ~11k input tokens; the assistant now starts with a small core set
 * (config ai-assistant.tools.core) and loads a group (products,
 * orders, content…) with find_tools when it needs one. Every tool is in
 * a group: those no pattern claims are in "other".
 */
final class ToolCatalog
{
    public const OTHER = 'other';

    /** @return list<string> */
    public function core(): array
    {
        return array_values(array_unique([FindTools::NAME, ...(array) config('ai-assistant.tools.core', [])]));
    }

    /** @return list<string> the group names find_tools takes */
    public function groups(): array
    {
        return [...array_keys($this->patterns()), self::OTHER];
    }

    /** The group a tool is in: the first whose pattern matches, else "other". */
    public function groupOf(string $tool): string
    {
        foreach ($this->patterns() as $group => $patterns) {
            foreach ($patterns as $pattern) {
                if (fnmatch($pattern, $tool)) {
                    return $group;
                }
            }
        }

        return self::OTHER;
    }

    /**
     * The tools a find_tools call loads: those in the groups it names, and
     * those whose name or description has every word of its "search".
     *
     * @param  list<string>  $groups
     * @param  array<string, string>  $available  name => description
     * @return list<string>
     */
    public function find(array $groups, ?string $search, array $available): array
    {
        $words = array_values(array_filter(preg_split('/[^\pL\pN]+/u', mb_strtolower((string) $search)) ?: [], fn (string $w): bool => mb_strlen($w) > 2));
        $found = [];
        foreach ($available as $name => $description) {
            if (in_array($this->groupOf($name), $groups, true)) {
                $found[] = $name;

                continue;
            }
            $haystack = mb_strtolower(str_replace('_', ' ', $name).' '.$description);
            foreach ($words as $word) {
                if (str_contains($haystack, $word)) {
                    $found[] = $name;

                    break;
                }
            }
        }

        return $found;
    }

    /** @return array<string, list<string>> group => name patterns (fnmatch) */
    private function patterns(): array
    {
        return array_map(fn ($patterns): array => array_values((array) $patterns), (array) config('ai-assistant.tools.groups', []));
    }
}
