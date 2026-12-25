<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;
use Sunrice\AiAssistant\Models\AssistantChange;
use Sunrice\AiAssistant\Tools\ConfirmationGate;
use Sunrice\Cms\Settings\CodeSettings;

beforeEach(function () {
    superAdmin();
    $this->folder = 'resources/views/aiacode'.getmypid();
    $this->css = 'public/aiacode'.getmypid();
    $this->cms = 'aiacode'.getmypid();
    config(['ai-assistant.templates.roots' => [$this->folder], 'ai-assistant.styles.roots' => [$this->css], 'ai-assistant.templates.check_paths' => [], 'sunrice-cms.ai.templates' => true]);
    File::ensureDirectoryExists(base_path($this->folder));
    File::ensureDirectoryExists(base_path($this->css));
    $this->page = $this->folder.'/page.blade.php';
    // The page as it is now, then what a change makes of it.
    $this->change = function (string $now, string $new): array {
        File::put(base_path($this->page), $now);

        return useTool('write_template', ['path' => $this->page, 'content' => $new]);
    };
    $this->confirm = fn (array $asked) => $this->postJson("/admin/ai-assistant/confirmations/{$asked['confirmation']['id']}/approve")->assertOk();
    $this->card = fn (array $asked): array => $this->getJson("/admin/ai-assistant/confirmations/{$asked['confirmation']['id']}/code")->assertOk()->json('code');
});

afterEach(function () {
    File::deleteDirectory(base_path($this->folder));
    File::deleteDirectory(base_path($this->css));
    File::deleteDirectory(resource_path('views/cms/'.$this->cms));
});

function headCode(): string
{
    app()->forgetInstance(CodeSettings::class);

    return app(CodeSettings::class)->head;
}

it('shows all of the site code on a card, and saves exactly that', function () {
    $code = "<script>\n  widget.start({ api_key: 'sk-live-0123456789abcdef0123456789' });\n</script>";
    $asked = useTool('update_settings', ['section' => 'code', 'values' => ['head' => $code]]);

    expect($asked['needs_confirmation'])->toBeTrue()->and($asked['confirmation']['title'])->toBe('Put code on the site: “Site code”')
        ->and($asked)->not->toHaveKey('call_after_confirm')
        ->and(($this->card)($asked))->toBe([['name' => 'Site code: In the <head>', 'code' => $code, 'new' => []]]) // Nothing masked.
        ->and(headCode())->toBe('')->and(AssistantChange::query()->count())->toBe(0);

    ($this->confirm)($asked);
    $done = useTool('update_settings', ['section' => 'code', 'values' => ['head' => '<script src="https://elsewhere.test/x.js"></script>']]);

    expect($done['changed'])->toBeTrue()->and(headCode())->toBe($code)
        // The Confirm is used up: the next change asks again.
        ->and(useTool('update_settings', ['section' => 'code', 'values' => ['head' => '<b>']]))->toHaveKey('needs_confirmation', true);
});

it('takes site code away without asking', function () {
    useConfirmedTool('update_settings', ['section' => 'code', 'values' => ['head' => '<meta name="a">']]);

    expect(useTool('update_settings', ['section' => 'code', 'values' => ['head' => '']])['changed'])->toBeTrue()->and(headCode())->toBe('');
});

it('asks before a template gets something that runs for visitors', function (string $adds) {
    $new = "<h1>Hi</h1>\n{$adds}";
    $asked = ($this->change)('<h1>Hi</h1>', $new);

    expect($asked['needs_confirmation'] ?? $asked)->toBeTrue()->and(File::get(base_path($this->page)))->toBe('<h1>Hi</h1>');
    [$card] = ($this->card)($asked);
    expect($card)->name->toBe($this->page)->code->toBe($new)->and($card['new'])->not->toBeEmpty()->and(implode($card['new']))->not->toContain('<h1>');

    ($this->confirm)($asked);
    expect(useTool('write_template', ['path' => $this->page, 'content' => 'Other'])['saved'])->toBeTrue()->and(File::get(base_path($this->page)))->toBe($new);
})->with([
    'a script' => '<script>track()</script>',
    'a script that is never closed' => '<SCRIPT src="/a.js">',
    'a frame' => '<iframe src="/map"></iframe>',
    'an event handler' => '<img src="/a.png" onerror="go()">',
    'an event handler without a space' => '<svg/onload=go()>',
    'an event handler of Alpine' => '<div x-data @click="go()"></div>',
    'a script as an address' => '<a href="java&#115;cript:go()">Hi</a>',
    'a picture from outside' => '<img src="https://elsewhere.test/a.png">',
    'an address without a scheme' => '<link rel="stylesheet" href="//elsewhere.test/a.css">',
    'an address in styles' => '<style>h1 { background: url(\2f\2f elsewhere.test/a.png) }</style>',
    'an address that looks like the site' => '<img src="https://localhost@elsewhere.test/a.png">',
    'a tag that Blade names' => '<{{ $tag }} src="/a.js">',
    'an attribute that Blade names' => '<img src="/a.png" {{ $name }}="go()">',
    'output that is not escaped' => "{!! str_replace('x', '', '<sxcript>') !!}",
]);

it('asks for what is new, and not for what was there', function (string $now, string $new, bool $asks) {
    expect(($this->change)($now, $new)['needs_confirmation'] ?? false)->toBe($asks)->and(File::get(base_path($this->page)) === $new)->toBe(! $asks);
})->with([
    'only words' => ['<h1>Hi</h1>', '<h1 class="big">Hello {{ $title ?? \'\' }}</h1>', false],
    'around a script that stays' => ['<p>A</p><script>a()</script><img src="https://cdn.test/a.png">', '<p>B</p><script>a()</script><img src="https://cdn.test/a.png">', false],
    'a script is taken away' => ['<p>A</p><script>a()</script>', '<p>A</p>', false],
    'a script says something else' => ['<script>a()</script>', '<script>b()</script>', true],
    'a script in a comment stays in it' => ['<p>A</p><!-- <script>a()</script> -->', '<p>B</p><!-- <script>a()</script> -->', false],
    'a script comes out of a comment' => ['<p>A</p>{{-- <script>a()</script> --}}', '<p>A</p><script>a()</script>', true],
    'a script comes out of a comment in styles' => ['<input accept="image/*"><style>/* </style><script>a()</script> */</style>', '<input accept="image/*"><style></style><script>a()</script></style>', true],
    'a script that was only text' => ['<p>&lt;script&gt;a()&lt;/script&gt;</p>', '<p><script>a()</script></p>', true],
    'addresses of the site itself' => ['<p>A</p>', '<a href="http://localhost/sale">A</a> <img src="/a.png"> <a href="{{ url(\'/\') }}">B</a>', false],
    'a drawing' => ['<p>A</p>', '<svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0"/></svg>', false],
    'a variable that is not escaped' => ['<p>A</p>', '<div>{!! $page?->body !!}</div>', false],
]);

it('asks before a stylesheet loads something from outside', function () {
    $write = fn (string $css): array => useTool('write_stylesheet', ['path' => $this->css.'/site.css', 'content' => $css]);

    expect($write('h1 { background: url(/a.png) }')['saved'])->toBeTrue()
        ->and($write('h1 { background: url(https://elsewhere.test/a.png) }'))->toHaveKey('needs_confirmation', true)
        ->and(File::get(base_path($this->css.'/site.css')))->toBe('h1 { background: url(/a.png) }');
});

it('asks before a template of the CMS gets a script', function () {
    $write = fn (string $content): array => useTool('cms_write_template', ['path' => $this->cms.'/page.blade.php', 'content' => $content]);
    $file = resource_path("views/cms/{$this->cms}/page.blade.php");

    expect($write('<p>A</p>')['changed'])->toBeTrue();
    $asked = $write('<p>A</p><script>a()</script>');
    expect($asked['needs_confirmation'])->toBeTrue()->and(File::get($file))->toBe('<p>A</p>')->and(($this->card)($asked)[0]['new'])->toBe(['<script>a()</script>']);

    ($this->confirm)($asked);
    expect($write('<p>Else</p>')['changed'])->toBeTrue()->and(File::get($file))->toBe('<p>A</p><script>a()</script>');
});

it('does nothing after Cancel, and shows the code to nobody else', function () {
    $asked = ($this->change)('A', 'B <script>a()</script>');
    $url = "/admin/ai-assistant/confirmations/{$asked['confirmation']['id']}";
    $me = auth()->user();
    superAdmin();
    $this->getJson("{$url}/code")->assertNotFound();

    $this->actingAs($me, 'web')->postJson("{$url}/cancel")->assertOk();
    expect(useTool('write_template', ['path' => $this->page, 'content' => 'B <script>a()</script>']))->toHaveKey('needs_confirmation', true)
        ->and(File::get(base_path($this->page)))->toBe('A');
});

it('says so when what was confirmed can no longer be saved', function () {
    $asked = ($this->change)('A', 'B <script>a()</script>');
    ($this->confirm)($asked);
    config(['ai-assistant.templates.roots' => ['resources/views/other']]);

    expect(useTool('write_template', ['path' => $this->page, 'content' => 'B <script>a()</script>'])['error'])->toContain('The confirmed call failed')
        ->and(app(ConfirmationGate::class)->find(auth()->user(), $asked['confirmation']['id'])['status'])->toBe('failed');
});
