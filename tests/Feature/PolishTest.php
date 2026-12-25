<?php

declare(strict_types=1);

use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\Data\ToolResult;
use Laravel\Ai\Streaming\Events\StreamEvent;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\TextEnd;
use Laravel\Ai\Streaming\Events\ToolInputStart;
use Laravel\Ai\Streaming\Events\ToolResult as ToolResultEvent;
use Laravel\Ai\Tools\Request;
use Sunrice\AiAssistant\Agent\StoreAssistant;
use Sunrice\AiAssistant\Agent\ToolLoading;
use Sunrice\AiAssistant\Http\Stream\AssistantProtocol;
use Sunrice\AiAssistant\Support\AssistantContext;
use Sunrice\AiAssistant\Tools\ConfirmLabel;
use Sunrice\AiAssistant\Tools\FindTools;
use Sunrice\AiAssistant\Tools\ToolCatalog;
use Sunrice\AiAssistant\Tools\ToolRegistry;
use Sunrice\Commerce\Features\Features;

/** The text parts a stream of events sends, joined. */
function sentText(array $events): string
{
    $protocol = new class(new AssistantContext) extends AssistantProtocol
    {
        /** @return list<array<string, mixed>> */
        public function map(StreamEvent $event): array
        {
            $part = $this->mapEvent($event);
            $parts = [...$this->pending, ...($part === null ? [] : [$part])];
            $this->pending = [];
            $this->textSent = $this->textSent || collect($parts)->contains('type', 'text-delta');

            return $parts;
        }

        /** @return list<array<string, string>> */
        public function end(): array
        {
            return $this->lastLine();
        }
    };
    $text = '';
    foreach ($events as $event) {
        foreach ($protocol->map($event) as $part) {
            $text .= $part['type'] === 'text-delta' ? $part['delta'] : '';
        }
    }
    foreach ($protocol->end() as $part) {
        $text .= $part['type'] === 'text-delta' ? $part['delta'] : '';
    }

    return $text;
}

function delta(string $part, string $text): TextDelta
{
    return new TextDelta('e', $part, $text, 0);
}

describe('the Confirm card', function () {
    beforeEach(fn () => superAdmin());

    it('says what goes to the trash in plain words, with its title', function () {
        $title = app(ConfirmLabel::class)->for('cms_trash_entry', ['id' => product('Sofa Oslo')->entry_id]);

        expect($title)->toBe('Move to trash: product “Sofa Oslo”');
        $draft = product('Meja');
        $draft->forceFill(['title' => null, 'draft_title' => 'QA AI assistant test'])->save();
        expect(app(ConfirmLabel::class)->for('cms_trash_entry', ['id' => $draft->entry_id]))->toBe('Move to trash: product “QA AI assistant test”');
        expect(app(ConfirmLabel::class)->for('cms_trash_entry', ['id' => product('Kursi')->entry_id], null, 'id'))->toStartWith('Pindahkan ke tempat sampah: ');
    });

    it('takes a store tool\'s own sentence, and never shows a tool name', function () {
        $label = app(ConfirmLabel::class);

        expect($label->for('commerce_update_order', [], 'This will cancel order #1042. Ask the user first, then call again with confirm: true.'))->toBe('Cancel order #1042')
            ->and($label->for('some_plugin_tool', [], 'Needs confirm: true.'))->toBe('Confirm this change')
            ->and($label->for('cms_trash_entry', ['id' => 999999]))->toBe('Move to trash: entry');
    });

    it('puts the plain title on the card of a store tool that asks', function () {
        $on = app(Features::class)->switchedOn('wishlist');
        $card = useTool('commerce_set_store_feature', ['feature' => 'wishlist', 'on' => ! $on])['confirmation'];

        expect($card['title'])->toStartWith('Switch ')->toContain('Wishlist')->not->toContain('commerce_');
    });

    it('tells the model not to ask again once the card shows', function () {
        $asked = useTool('cms_trash_entry', ['id' => product()->entry_id]);

        expect($asked['note'])->toContain('don\'t ask again')->and(array_key_first($asked))->toBe('needs_confirmation');
    });
});

describe('the reply text', function () {
    it('drops the text before a tool call (narrating steps) and keeps the answer', function () {
        $text = sentText([
            delta('t1', 'First I\'ll look up the products, then I\'ll count them.'),
            new ToolInputStart('e', 'call_1', 'commerce_list_products', 0),
            new TextEnd('e', 't1', 0),
            delta('t2', '17 products are published.'),
            new TextEnd('e', 't2', 0),
        ]);

        expect($text)->toBe('17 products are published.');
    });

    it('still says its last line when every line led to a tool call (out of steps)', function () {
        $text = sentText([
            delta('t1', 'Checking the products.'),
            new ToolInputStart('e', 'call_1', 'commerce_list_products', 0),
            new TextEnd('e', 't1', 0),
            delta('t2', 'No product by that name; checking vouchers.'),
            new ToolInputStart('e', 'call_2', 'find_tools', 0),
            new TextEnd('e', 't2', 0),
        ]);

        expect($text)->toBe('No product by that name; checking vouchers.');
    });

    it('streams a long answer as it comes', function () {
        $long = str_repeat('Sofa Oslo sells well. ', 20);

        expect(sentText([delta('t1', $long), delta('t1', 'The end.'), new TextEnd('e', 't1', 0)]))->toBe($long.'The end.');
    });

    it('asks once: after a Confirm card the reply is one short line or nothing', function () {
        $card = new ToolResultEvent('e', new ToolResult('call_1', 'cms_trash_entry', ['id' => 28], '{"needs_confirmation":true,"confirmation":{"id":"x"}}'), true, null, 0);

        expect(sentText([$card, delta('t1', 'Do you want me to move the page to the trash?'), new TextEnd('e', 't1', 0)]))->toBe('')
            ->and(sentText([$card, delta('t1', "Press Confirm to move it.\nIt can be restored later from the trash."), new TextEnd('e', 't1', 0)]))->toBe('Press Confirm to move it.')
            ->and(AssistantProtocol::afterConfirmCard('Waiting for your Confirm.'))->toBe('Waiting for your Confirm.');
    });
});

describe('tool loading', function () {
    it('sends only the core tools and find_tools at first', function () {
        $user = superAdmin();
        $loading = new ToolLoading(new FindTools(app(ToolRegistry::class)->for($user)));

        $names = $loading->names([new UserMessage('How many products are published?')]);

        expect($names)->toContain('find_tools', 'commerce_list_products', 'cms_trash_entry')
            ->not->toContain('commerce_update_order', 'cms_save_menu', 'write_stylesheet')
            ->and(count($names))->toBeLessThan(10);
    });

    it('loads a group find_tools asked for, and keeps tools already called', function () {
        $user = superAdmin();
        $loading = new ToolLoading(new FindTools(app(ToolRegistry::class)->for($user)));

        $names = $loading->names([
            new UserMessage('Add a Sale link to the menu'),
            new AssistantMessage('', collect([new ToolCall('c1', 'find_tools', ['groups' => ['content']]), new ToolCall('c2', 'write_stylesheet', [])])),
        ]);

        expect($names)->toContain('cms_save_menu', 'cms_save_entry', 'write_stylesheet')->not->toContain('commerce_refund_order');
    });

    it('reaches every tool through some group', function () {
        $user = superAdmin();
        $tools = app(ToolRegistry::class)->for($user);
        $finder = new FindTools($tools);

        $reachable = $finder->found(['groups' => app(ToolCatalog::class)->groups()]);

        expect(array_diff(array_map(fn ($tool) => $tool->name(), $tools), $reachable))->toBe([]);
    });

    it('finds only tools the admin may use', function () {
        $user = admin('ai-assistant.use');
        $tools = app(ToolRegistry::class)->for($user);

        $found = (new FindTools($tools))->found(['groups' => app(ToolCatalog::class)->groups()]);

        expect($found)->not->toBe([])->not->toContain('commerce_refund_order', 'cms_save_entry', 'write_template')
            ->and(array_diff($found, array_map(fn ($tool) => $tool->name(), $tools)))->toBe([]);
    });

    it('refuses a loaded tool the admin may not use when it runs', function () {
        admin('ai-assistant.use');

        $result = useTool('cms_save_menu', ['handle' => 'main', 'items' => '[]']);

        expect($result['error'])->toContain('permission');
    });

    it('answers find_tools with the tools and how to use them', function () {
        $user = superAdmin();
        app(AssistantContext::class)->user = $user;
        $finder = new FindTools(app(ToolRegistry::class)->for($user));

        $result = json_decode($finder->handle(new Request(['groups' => ['orders']])), true)['store_data'];

        expect($result['loaded'])->toContain('commerce_list_orders', 'commerce_refund_order')->not->toContain('cms_save_menu')
            ->and($result['how'])->toBeString();
    });

    it('shortens tool results from earlier turns, not this one\'s, nor a Confirm card', function () {
        $long = str_repeat('x', 5000);
        $card = '{"needs_confirmation":true,"call_after_confirm":{"id":28,"confirm":true},"pad":"'.$long.'"}';
        $messages = (new ToolLoading(new FindTools))->shortened([
            new UserMessage('first'),
            new ToolResultMessage(collect([new ToolResult('c1', 'commerce_list_products', [], $long), new ToolResult('c2', 'cms_trash_entry', [], $card)])),
            new UserMessage('second'),
            new ToolResultMessage(collect([new ToolResult('c3', 'commerce_list_products', [], $long)])),
        ]);

        expect(mb_strlen($messages[1]->toolResults[0]->result))->toBeLessThan(1400)
            ->and($messages[1]->toolResults[1]->result)->toBe($card)
            ->and($messages[3]->toolResults[0]->result)->toBe($long);
    });

    it('runs a chat where the model loads a group, then uses one of its tools', function () {
        superAdmin();
        $product = product('Rak Buku');
        StoreAssistant::fake([
            new ToolCall('call_0', 'find_tools', ['groups' => ['content']]),
            new ToolCall('call_1', 'cms_save_entry', ['id' => $product->entry_id, 'title' => 'Rak Buku Jati']),
            'Renamed.',
        ]);

        $body = $this->post('/admin/ai-assistant/chat', chatBody('Rename Rak Buku to Rak Buku Jati'))->streamedContent();

        expect($body)->toContain('change_id')->and(streamedText($body))->toBe('Renamed.');
    });
});
