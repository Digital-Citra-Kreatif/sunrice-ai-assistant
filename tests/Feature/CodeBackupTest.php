<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Sunrice\Admin\Ai\CodeBackups;
use Sunrice\AiAssistant\Models\AssistantChange;
use Sunrice\AiAssistant\Templates\TemplateFiles;
use Sunrice\AiAssistant\Tools\Write\WriteStylesheet;
use Sunrice\AiAssistant\Tools\Write\WriteTemplate;

beforeEach(function () {
    $this->user = superAdmin();
    $this->folder = 'resources/views/aiabackup'.getmypid();
    $this->css = 'public/aiabackup'.getmypid();
    // Each test its own storage, so backups (and an unwritable one) stay apart.
    $this->storage = base_path('storage/aiatest-'.getmypid().'-'.bin2hex(random_bytes(3)));
    $this->app->useStoragePath($this->storage);
    config([
        'ai-assistant.templates.roots' => [$this->folder],
        'ai-assistant.styles.roots' => [$this->css],
        'ai-assistant.templates.check_paths' => ['/aia-backup-page'],
    ]);
    File::ensureDirectoryExists(base_path($this->folder));
    File::ensureDirectoryExists(base_path($this->css));
    File::put(base_path($this->folder.'/page.blade.php'), '<h1>{{ $title }}</h1>');
    File::put(base_path($this->css.'/site.css'), 'h1 { color: red; }');
    $view = str_replace('/', '.', substr($this->folder, strlen('resources/views/'))).'.page';
    Route::get('/aia-backup-page', fn () => view($view, ['title' => 'Sofa']));
});

afterEach(function () {
    File::deleteDirectory(base_path($this->folder));
    File::deleteDirectory(base_path($this->css));
    File::deleteDirectory($this->storage);
});

function writeFile(string $tool, array $arguments): array
{
    return runTool($tool, $arguments);
}

it('backs up a template before write_template changes it', function () {
    $result = writeFile(WriteTemplate::class, ['path' => $this->folder.'/page.blade.php', 'content' => '<h1 class="big">{{ $title }}</h1>']);

    expect($result['changed'])->toBeTrue()
        ->and($result['backup'])->toMatch('#^storage/aiatest-[^/]+/app/ai-backups/\d{8}-\d{6}-write_template-[a-z0-9]{6}$#')
        ->and($result['note'])->toContain($result['backup']);
    $backup = $this->storage.'/app/ai-backups/'.basename($result['backup']);
    expect(File::get($backup.'/'.$this->folder.'/page.blade.php'))->toBe('<h1>{{ $title }}</h1>');

    $manifest = json_decode(File::get($backup.'/manifest.json'), true);
    expect($manifest)->toHaveKeys(['time', 'user', 'token', 'tool', 'conversation_id', 'files'])
        ->and($manifest['tool'])->toBe('write_template')
        ->and($manifest['user'])->toBe(['id' => $this->user->id, 'email' => $this->user->email])
        ->and($manifest['token'])->toBeNull()
        ->and($manifest['files'])->toBe([['path' => $this->folder.'/page.blade.php', 'action' => 'changed',
            'sha256' => hash('sha256', '<h1>{{ $title }}</h1>'), 'size' => strlen('<h1>{{ $title }}</h1>')]])
        ->and(AssistantChange::query()->sole()->after['backup'])->toBe($result['backup']);
});

it('backs up a stylesheet before write_stylesheet changes it, and notes a new one as created', function () {
    $changed = writeFile(WriteStylesheet::class, ['path' => $this->css.'/site.css', 'content' => 'h1 { color: blue; }']);
    $created = writeFile(WriteStylesheet::class, ['path' => $this->css.'/extra.css', 'content' => 'p { margin: 0; }']);

    expect($changed['backup'])->toMatch('#/\d{8}-\d{6}-write_stylesheet-[a-z0-9]{6}$#');
    $folder = $this->storage.'/app/ai-backups/'.basename($changed['backup']);
    expect(File::get($folder.'/'.$this->css.'/site.css'))->toBe('h1 { color: red; }');
    $files = json_decode(File::get($this->storage.'/app/ai-backups/'.basename($created['backup']).'/manifest.json'), true)['files'];
    expect($files)->toBe([['path' => $this->css.'/extra.css', 'action' => 'created', 'sha256' => null, 'size' => null]]);
});

it('changes nothing and says so when the backup can\'t be written', function () {
    // A file where the backups' folder should be: nothing can be written there.
    File::ensureDirectoryExists($this->storage.'/app');
    File::put($this->storage.'/app/ai-backups', 'not a folder');

    $result = writeFile(WriteTemplate::class, ['path' => $this->folder.'/page.blade.php', 'content' => '<h1 class="big">{{ $title }}</h1>']);

    expect($result['error'])->toContain('backup couldn\'t be written')->toContain('left as it was')
        ->and(File::get(base_path($this->folder.'/page.blade.php')))->toBe('<h1>{{ $title }}</h1>')
        ->and(AssistantChange::query()->count())->toBe(0);
});

it('backs up a file it created before Undo removes it', function () {
    writeFile(WriteTemplate::class, ['path' => $this->folder.'/extra.blade.php', 'content' => '<p>New</p>']);
    $change = AssistantChange::query()->sole();

    $this->postJson("/admin/ai-assistant/changes/{$change->id}/undo")->assertOk();

    expect(File::exists(base_path($this->folder.'/extra.blade.php')))->toBeFalse();
    $undo = collect(File::directories($this->storage.'/app/ai-backups'))->first(fn (string $dir): bool => str_contains(basename($dir), '-undo-'));
    expect($undo)->not->toBeNull()
        ->and(File::get($undo.'/'.$this->folder.'/extra.blade.php'))->toBe('<p>New</p>');
    $manifest = json_decode(File::get($undo.'/manifest.json'), true);
    expect($manifest['tool'])->toBe('undo')->and($manifest['change_id'])->toBe($change->id)
        ->and($manifest['files'][0]['action'])->toBe('deleted');
});

it('lets Sunrice\'s code_backups put a backed-up template back', function () {
    $result = writeFile(WriteTemplate::class, ['path' => $this->folder.'/page.blade.php', 'content' => '<h1 class="big">{{ $title }}</h1>']);
    $backups = app(CodeBackups::class);
    // The app registered its configured folders at boot; this test's are set later.
    app(TemplateFiles::class)->restorable($backups);

    expect(collect($backups->visibleTo($this->user))->pluck('id'))->toContain(basename($result['backup']));
    $restored = $backups->restore(basename($result['backup']), $this->user);

    expect($restored['restored'])->toBe([$this->folder.'/page.blade.php'])
        ->and(File::get(base_path($this->folder.'/page.blade.php')))->toBe('<h1>{{ $title }}</h1>');
});

it('backs up code settings: Sunrice when update_settings changes them from the chat, the assistant when Undo puts them back', function () {
    $result = useConfirmedTool('update_settings', ['section' => 'code', 'values' => ['head' => '<meta name="aia" content="1">']]);

    expect($result['changed'])->toBeTrue()
        ->and($result['result']['backup'])->toMatch('#/ai-backups/\d{8}-\d{6}-update_settings-[a-z0-9]{6}$#');
    $change = AssistantChange::query()->sole();
    expect($change->after['backup'])->toBe($result['result']['backup']);

    $this->postJson("/admin/ai-assistant/changes/{$change->id}/undo")->assertOk();

    $undo = collect(File::directories($this->storage.'/app/ai-backups'))->first(fn (string $dir): bool => str_contains(basename($dir), '-undo-'));
    expect($undo)->not->toBeNull()
        ->and(File::get($undo.'/settings/code/head.html'))->toBe('<meta name="aia" content="1">')
        ->and(json_decode(File::get($undo.'/manifest.json'), true)['change_id'])->toBe($change->id);
});

it('can retry an undo after backup storage recovers and refuses a second undo', function () {
    $path = $this->folder.'/page.blade.php';
    $original = File::get(base_path($path));
    writeFile(WriteTemplate::class, ['path' => $path, 'content' => '<p>Updated</p>']);
    $change = AssistantChange::query()->sole();
    $url = "/admin/ai-assistant/changes/{$change->id}/undo";
    $backups = $this->storage.'/app/ai-backups';
    File::moveDirectory($backups, $backups.'-held');
    File::put($backups, 'offline');

    $this->postJson($url)->assertUnprocessable();
    expect($change->fresh()->reverted_at)->toBeNull()
        ->and(File::get(base_path($path)))->toBe('<p>Updated</p>');

    File::delete($backups);
    File::moveDirectory($backups.'-held', $backups);
    $this->postJson($url)->assertOk();
    expect(File::get(base_path($path)))->toBe($original);
    File::put(base_path($path), '<p>Later</p>');
    $this->postJson($url)->assertUnprocessable();
    expect(File::get(base_path($path)))->toBe('<p>Later</p>');
});
