<?php

declare(strict_types=1);

use Sunrice\AiAssistant\Changes\Undo;
use Sunrice\AiAssistant\Models\AssistantChange;
use Symfony\Component\Finder\Finder;

function sourceCode(string ...$except): string
{
    $root = dirname(__DIR__, 2);
    $code = '';
    foreach (Finder::create()->files()->in(["{$root}/src", "{$root}/config", "{$root}/resources/js"])->notPath($except)->name(['*.php', '*.ts', '*.tsx']) as $file) {
        $code .= $file->getExtension() === 'php' ? php_strip_whitespace($file->getPathname()) : $file->getContents();
    }

    return $code;
}

/**
 * The screens for customers also use texts of sunrice/saas, so tests/Customers/BootTest.php looks at those.
 *
 * @return list<string> the texts that staff read: t(), __(), and the labels of the panel, which translates them itself
 */
function textsOnScreen(): array
{
    $text = "'((?:[^'\\\\]|\\\\.)*)'";
    preg_match_all("/(?:(?<![\\w>])(?:t|__)\\(|->(?:label|short|help)\\(|[{,]\\s*(?:label|text): |'label' ?=> ?|Permission::make\\([\\w:]+, ?){$text}/", sourceCode('Customers', 'Testing', 'scope.tsx'), $found);

    return array_values(array_unique(array_map(stripslashes(...), $found[1])));
}

it('has an Indonesian text for each text on the screen', function () {
    $texts = textsOnScreen();
    $indonesian = app('translator')->getLoader()->load('id', '*', '*');

    expect(count($texts))->toBeGreaterThan(180)
        ->and(array_values(array_filter($texts, fn (string $text): bool => ! array_key_exists($text, $indonesian))))->toBe([]);
});

it('keeps the placeholders in Indonesian, and no text that is not used', function () {
    $code = str_replace("\\'", "'", sourceCode());
    $placeholders = fn (string $text): array => preg_match_all('/:[a-z]+/', $text, $found) ? collect($found[0])->sort()->values()->all() : [];

    foreach (json_decode((string) file_get_contents(dirname(__DIR__, 2).'/lang/id.json'), true, flags: JSON_THROW_ON_ERROR) as $english => $indonesian) {
        expect(str_contains($code, "'{$english}'"))->toBeTrue("\"{$english}\" is not used.")
            ->and($placeholders($indonesian))->toBe($placeholders($english));
    }
});

it('says in the language of the panel why Undo didn\'t go', function () {
    $user = superAdmin();
    app()->setLocale('id');
    $change = AssistantChange::query()->create(['user_id' => $user->id, 'tool' => 'save_record', 'area' => 'other', 'kind' => 'journal', 'subject' => 'x', 'label' => 'x', 'reverted_at' => now()]);

    expect(app(Undo::class)->refusal($change, $user))->toBe('Perubahan ini sudah diurungkan.');
});
