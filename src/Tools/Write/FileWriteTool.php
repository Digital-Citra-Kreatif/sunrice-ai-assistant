<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools\Write;

use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Ai\Tools\Request;
use Sunrice\Admin\Ai\CodeBackupFailed;
use Sunrice\AiAssistant\Changes\ChangeRecorder;
use Sunrice\AiAssistant\Changes\CodeBackup;
use Sunrice\AiAssistant\Support\AssistantContext;
use Sunrice\AiAssistant\Templates\PageCheck;
use Sunrice\AiAssistant\Templates\SiteCode;
use Sunrice\AiAssistant\Templates\TemplateFiles;
use Sunrice\AiAssistant\Tools\AssistantTool;
use Sunrice\AiAssistant\Tools\ConfirmationGate;
use Sunrice\AiAssistant\Tools\ConfirmLabel;
use Sunrice\AiAssistant\Tools\ToolRefusal;
use Throwable;

/**
 * Writes a template or stylesheet: checked first, the old version backed
 * up on disk (CodeBackup: storage/app/ai-backups/…, no backup, no change)
 * and kept for Undo, then the site's pages loaded; a page that breaks
 * puts the old version straight back. Logged in the activity log. What adds
 * code that runs for visitors (SiteCode) waits for the admin's Confirm.
 */
abstract class FileWriteTool extends AssistantTool
{
    abstract protected function kind(): string;

    public function area(): ?string
    {
        return 'layout';
    }

    /** @return array{path: string, trusted: list<string|null>, check: ?string, label: string} the file, and the sources whose code is the theme's own */
    abstract protected function target(Request $request): array;

    /** @return array<string, mixed> */
    protected function run(Request $request): array
    {
        $user = app(AssistantContext::class)->user ?? auth()->user();
        $gate = app(ConfirmationGate::class);
        $approved = $user instanceof Authenticatable ? $gate->consumeCode($user, $this->name()) ?? $gate->consume($user, $this->name(), $request->all()) : null;
        if ($approved === null) {
            return $this->write($request);
        }
        try {
            return $this->write(new Request($approved['arguments']), confirmed: true);
        } catch (Throwable $e) {
            $gate->failed($user, $approved['card']);
            $e instanceof ToolRefusal || report($e);
            throw new ToolRefusal('The confirmed call failed'.($e instanceof ToolRefusal ? ': '.$e->getMessage() : '.').' '.self::FAILED_NOTE);
        }
    }

    /** @return array<string, mixed> */
    private function write(Request $request, bool $confirmed = false): array
    {
        ['path' => $path, 'trusted' => $trusted, 'check' => $checkPath, 'label' => $label] = $this->target($request);
        $content = $this->content($request);
        $files = app(TemplateFiles::class);
        $kind = $this->kind();
        $path = $files->check($kind, $path);
        $before = $files->read($path);
        if ($before === $content) {
            return ['saved' => true, 'changed' => false, 'note' => 'The file already has this content.'];
        }
        $kind === TemplateFiles::TEMPLATE ? $files->validateTemplate($content, [$before, ...$trusted]) : $files->validateStylesheet($content);
        $code = $confirmed ? null : app(SiteCode::class)->inFile($path, $content, [$before, ...$trusted]);
        if ($code !== null) {
            $user = app(AssistantContext::class)->user ?? auth()->user();
            $user instanceof Authenticatable || throw new ToolRefusal('This needs the admin\'s Confirm in the chat; nothing was changed.');
            $title = app(ConfirmLabel::class)->for($this->name(), ['path' => $path], null, app()->getLocale(), 'code');

            return $this->askToConfirm(app(ConfirmationGate::class)->request($user, $this->name(), $request->all(), $title, $title, $code, app(ConfirmLabel::class)->button(null, app()->getLocale(), 'code')), $request->all());
        }

        $paths = array_values(array_filter([...(array) config('ai-assistant.templates.check_paths', ['/']), $checkPath], fn ($p) => is_string($p) && str_starts_with($p, '/')));
        // A page that's already broken isn't this change's doing.
        $brokenBefore = app(PageCheck::class)->broken($paths);
        try {
            $backup = app(CodeBackup::class)->before($this->name(), $path, $before, $content);
        } catch (CodeBackupFailed $e) {
            throw new ToolRefusal($e->getMessage().' Tell the admin the file was left as it was.');
        }
        $files->put($path, $content);
        $broken = array_diff_key(app(PageCheck::class)->broken($paths), $brokenBefore);
        if ($broken !== []) {
            $files->put($path, $before);
            $what = collect($broken)->map(fn (string $error, string $page) => "{$page}: {$error}")->implode('; ');

            throw new ToolRefusal("The change broke the site, so the old version was put back straight away ({$what}). Nothing changed. Fix the {$kind} and try again.");
        }

        $verb = $before === null ? 'created' : 'edited';
        $change = app(ChangeRecorder::class)->record('layout', $kind, $this->name(), $path, ucfirst($kind).' '.$path,
            ['content' => self::excerpt($before), 'exists' => $before !== null], ['content' => self::excerpt($content), 'backup' => $backup],
            ['path' => $path, 'content' => $before, 'backup' => $backup]);
        app(ChangeRecorder::class)->activity("{$verb} {$kind}", $kind, $path, $label, ['note' => 'Via the AI assistant (change #'.$change->id.')']);

        return ['saved' => true, 'changed' => true, 'path' => $path, 'backup' => $backup, 'checked_pages' => $paths, 'change_id' => $change->id,
            'change' => $change->card(), 'note' => "Done and live; the checked pages still load. The admin sees this change with an Undo button. The old version is backed up in {$backup}: tell the admin."];
    }

    private static function excerpt(?string $content): ?string
    {
        return $content === null ? null : (strlen($content) > 60000 ? substr($content, 0, 60000)."\n…" : $content);
    }

    private function content(Request $request): string
    {
        $content = $request['content'] ?? null;
        if (! is_string($content) || trim($content) === '') {
            throw new ToolRefusal('Send the whole new content.');
        }
        if (str_contains($content, '[redacted]')) {
            throw new ToolRefusal('The content has "[redacted]" in it: something was masked when you read it. Keep that part of the original instead of writing the mask.');
        }

        return $content;
    }
}
