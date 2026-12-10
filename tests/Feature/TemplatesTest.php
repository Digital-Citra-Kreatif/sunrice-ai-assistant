<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Laravel\Ai\Tools\Request;
use Sunrice\Admin\Activity\Activity;
use Sunrice\AiAssistant\Models\AssistantChange;
use Sunrice\AiAssistant\Support\AssistantContext;
use Sunrice\AiAssistant\Templates\CodeScanner;
use Sunrice\AiAssistant\Tools\Read\ReadTemplate;
use Sunrice\AiAssistant\Tools\Write\WriteStylesheet;
use Sunrice\AiAssistant\Tools\Write\WriteTemplate;

beforeEach(function () {
    $this->folder = 'resources/views/aiatest'.getmypid();
    $this->css = 'public/aiatest'.getmypid();
    config([
        'ai-assistant.templates.roots' => [$this->folder],
        'ai-assistant.styles.roots' => [$this->css],
        'ai-assistant.templates.check_paths' => ['/aia-page'],
    ]);
    File::ensureDirectoryExists(base_path($this->folder));
    File::put(base_path($this->folder.'/page.blade.php'), '<h1>{{ $title }}</h1>');
    $view = str_replace('/', '.', substr($this->folder, strlen('resources/views/'))).'.page';
    $this->view = $view;
    Route::get('/aia-page', fn () => view($view, ['title' => 'Sofa']));
    superAdmin();
    app(AssistantContext::class)->user = auth()->user();
});

afterEach(function () {
    File::deleteDirectory(base_path($this->folder));
    File::deleteDirectory(base_path($this->css));
});

function write(array $arguments, string $tool = WriteTemplate::class): array
{
    return json_decode(app($tool)->handle(new Request($arguments)), true);
}

it('writes a template, keeps the old one, logs it, and undo puts it back', function () {
    $result = write(['path' => $this->folder.'/page.blade.php', 'content' => '<h1 class="big">{{ $title }}</h1>']);

    expect($result['saved'])->toBeTrue()->and($result['changed'])->toBeTrue()
        ->and(File::get(base_path($this->folder.'/page.blade.php')))->toBe('<h1 class="big">{{ $title }}</h1>')
        ->and($this->get('/aia-page')->assertOk()->getContent())->toContain('class="big"');
    $change = AssistantChange::query()->sole();
    expect($change->kind)->toBe('template')->and($change->before['content'])->toBe('<h1>{{ $title }}</h1>')
        ->and(Activity::query()->where('action', 'edited template')->where('source', 'ai')->exists())->toBeTrue();

    $this->postJson("/admin/ai-assistant/changes/{$change->id}/undo")->assertOk();
    expect(File::get(base_path($this->folder.'/page.blade.php')))->toBe('<h1>{{ $title }}</h1>');
});

it('removes a template it created when undone', function () {
    write(['path' => $this->folder.'/extra.blade.php', 'content' => '<p>New</p>']);
    expect(File::exists(base_path($this->folder.'/extra.blade.php')))->toBeTrue();

    $this->postJson('/admin/ai-assistant/changes/'.AssistantChange::query()->sole()->id.'/undo')->assertOk();
    expect(File::exists(base_path($this->folder.'/extra.blade.php')))->toBeFalse();
});

it('puts the old template straight back when the page breaks', function () {
    $result = write(['path' => $this->folder.'/page.blade.php', 'content' => '<h1>{{ $title->missing->deeper }}</h1>']);

    expect($result['error'])->toContain('broke the site')
        ->and(File::get(base_path($this->folder.'/page.blade.php')))->toBe('<h1>{{ $title }}</h1>')
        ->and(AssistantChange::query()->count())->toBe(0);
});

it('refuses a template that doesn\'t compile', function () {
    $result = write(['path' => $this->folder.'/page.blade.php', 'content' => '@foreach($items as $item) <li>{{ $item }}</li>']);

    expect($result['error'])->toContain('PHP error')->and(File::get(base_path($this->folder.'/page.blade.php')))->toBe('<h1>{{ $title }}</h1>');
});

it('refuses templates that reach past presentation', function (string $content) {
    $result = write(['path' => $this->folder.'/page.blade.php', 'content' => $content]);

    expect($result['error'])->toStartWith('Not saved')->and(File::get(base_path($this->folder.'/page.blade.php')))->toBe('<h1>{{ $title }}</h1>');
})->with([
    'env' => ['{{ env(\'APP_KEY\') }}'],
    'config' => ['{{ config(\'database.connections\') }}'],
    'php block' => ['@php system(\'ls\'); @endphp'],
    'php tag' => ['<?php echo 1; ?>'],
    'shell' => ['{{ shell_exec(\'cat .env\') }}'],
    'backticks' => ['{{ `ls` }}'],
    'file read' => ['{!! file_get_contents(base_path(\'.env\')) !!}'],
    'database' => ['{{ \Illuminate\Support\Facades\DB::table(\'users\')->get() }}'],
    'facade' => ['{{ DB::select(\'select 1\') }}'],
    'container' => ['{{ app(\'config\') }}'],
    'new object' => ['{{ new \SplFileObject(\'/etc/passwd\') }}'],
    'superglobal' => ['{{ $_ENV[\'APP_KEY\'] }}'],
    'variable function' => ['{{ $f(\'ls\') }}'],
    'directive argument' => ['@if(unlink(\'x\')) x @endif'],
    'component attribute' => ['<x-foo :bar="exec(\'ls\')" />'],
    'model write' => ['{{ $product->delete() }}'],
]);

it('lets ordinary Blade through', function () {
    expect(app(CodeScanner::class)->problems(<<<'BLADE'
        @extends('layouts.app')
        @section('content')
            @foreach($products as $product)
                <x-commerce::price :amount="$product->price" class="mt-2" />
                <a href="{{ route('commerce.product', $product->slug) }}">{{ Str::limit($product->title, 40) }}</a>
                @if($loop->last) <hr> @endif
            @endforeach
            {{ __('Add to cart') }} {{ number_format($total) }}
            @include('partials.footer', ['year' => now()->year])
        @endsection
        BLADE))->toBe([]);
});

it('trusts code that was already in the template it replaces', function () {
    $theme = '@php $x = 1; @endphp <p>{{ config(\'app.name\') }}</p>';

    expect(app(CodeScanner::class)->problems($theme.'<p>new</p>', [$theme]))->toBe([])
        ->and(app(CodeScanner::class)->problems($theme.'{{ env(\'X\') }}', [$theme]))->not->toBe([]);
});

it('writes only inside the theme folders', function (string $path) {
    $result = write(['path' => $path, 'content' => '<p>x</p>']);

    expect($result)->toHaveKey('error');
})->with([
    '../../.env.blade.php',
    'app/Models/User.blade.php',
    'config/app.blade.php',
    'routes/web.blade.php',
    'resources/views/welcome.blade.php',
    'vendor/sunrice/admin/resources/views/x.blade.php',
    'resources/views/vendor/sunrice-admin/app.blade.php',
    'database/migrations/x.blade.php',
]);

it('writes only Blade templates as templates', function () {
    expect(write(['path' => $this->folder.'/evil.php', 'content' => '<?php phpinfo();'])['error'])->toBe('Only .blade.php files can be changed here.');
});

it('writes an override of a view in a readable namespace', function () {
    config(['ai-assistant.templates.roots' => [$this->folder, 'resources/views/vendor/commerce']]);
    $source = json_decode(app(ReadTemplate::class)->handle(new Request(['view' => 'commerce::components.dialog'])), true);
    expect($source['store_data']['override'])->toBeFalse()->and($source['store_data']['path'])->toBe('resources/views/vendor/commerce/components/dialog.blade.php');

    try {
        $result = write(['view' => 'commerce::components.dialog', 'content' => $source['store_data']['source']."\n{{-- tweaked --}}"]);
        expect($result['saved'] ?? null)->toBeTrue()->and($result['path'])->toBe('resources/views/vendor/commerce/components/dialog.blade.php');
    } finally {
        File::delete(base_path('resources/views/vendor/commerce/components/dialog.blade.php'));
    }
})->skip(fn () => ! view()->exists('commerce::components.dialog'), 'The package has no such view.');

it('writes stylesheets, CSS only', function () {
    $ok = write(['path' => $this->css.'/theme.css', 'content' => '.commerce-buy { color: #c00; }'], WriteStylesheet::class);
    expect($ok['saved'])->toBeTrue()->and(File::get(base_path($this->css.'/theme.css')))->toBe('.commerce-buy { color: #c00; }');

    expect(write(['path' => $this->css.'/theme.css', 'content' => '</style><script>alert(1)</script>'], WriteStylesheet::class)['error'])->toContain('CSS only')
        ->and(write(['path' => $this->css.'/theme.css', 'content' => '.a { color: red;'], WriteStylesheet::class)['error'])->toContain('braces')
        ->and(write(['path' => $this->css.'/theme.css', 'content' => '@import url(https://evil.example/x.css);'], WriteStylesheet::class)['error'])->toContain('other sites')
        ->and(write(['path' => 'public/index.css', 'content' => 'a{}'], WriteStylesheet::class))->toHaveKey('error');
});
