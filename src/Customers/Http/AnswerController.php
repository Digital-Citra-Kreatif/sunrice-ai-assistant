<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers\Http;

use Illuminate\Http\Request;
use Laravel\Ai\Responses\StreamableAgentResponse;
use Laravel\Ai\Responses\StreamedAgentResponse;
use Sunrice\Admin\Panel;
use Sunrice\AiAssistant\Agent\FailoverStream;
use Sunrice\AiAssistant\Agent\ModelChain;
use Sunrice\AiAssistant\Customers\Chat\Chats;
use Sunrice\AiAssistant\Customers\Chat\CustomerAgent;
use Sunrice\AiAssistant\Customers\Chat\CustomerProtocol;
use Sunrice\AiAssistant\Customers\Chat\NotNow;
use Sunrice\AiAssistant\Customers\Chat\StepMeter;
use Sunrice\AiAssistant\Customers\Chat\Things;
use Sunrice\AiAssistant\Customers\Chat\Turn;
use Sunrice\AiAssistant\Customers\Companies;
use Sunrice\AiAssistant\Customers\Conversation;
use Sunrice\AiAssistant\Customers\CreditLedger;
use Sunrice\AiAssistant\Customers\CustomerAssistantPlugin;
use Sunrice\AiAssistant\Customers\CustomerSettings;
use Sunrice\AiAssistant\Customers\EightQuestions;
use Sunrice\AiAssistant\Customers\Refusal;
use Sunrice\AiAssistant\Support\AssistantContext;
use Sunrice\Saas\Workspaces\Workspace;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * One message, and its answer as a stream. Only the text of the message is
 * taken from the browser, and which companies its person was told of: the
 * rest is what the server keeps of the chat and what staff chose.
 */
final readonly class AnswerController
{
    public function __construct(private Chats $chats, private EightQuestions $questions, private ModelChain $models, private CreditLedger $ledger) {}

    public function __invoke(Request $request, string $chat): Response
    {
        $user = $request->user();
        $values = $request->validate([
            'message' => ['required', 'string', 'max:8000'],
            'companies' => ['present', 'array', 'max:50'],
            'companies.*' => ['string', 'max:200'],
        ]);
        $found = $this->chats->find($user, $chat) ?? throw NotNow::refused(Refusal::NotFound);
        $why = $this->questions->ask($user, $found);
        $why === null || throw NotNow::refused($why);
        $chain = app(CustomerSettings::class)->chain();
        array_diff(Companies::behind($chain), $values['companies']) === []
            || throw new NotNow('notice', __('Who gets your messages has changed. Read it, and send your message again.'));
        $turn = Turn::begin($found);
        try {
            $found->touch(); // The cleanup looks at the last message.

            return $this->answer($found, $values['message'], $chain, $turn);
        } catch (Throwable $e) {
            $turn->end();

            throw $e;
        }
    }

    /** @param  list<array{provider: string, model: string}>  $chain */
    private function answer(Conversation $chat, string $text, array $chain, Turn $turn): Response
    {
        config(['ai.conversations.generate_title' => false]);
        $meter = new StepMeter($chat->id, $chain, $this->questions, $this->ledger, $turn);
        [$about, $scope] = [$this->about(), $this->scope($chat)];

        $stream = FailoverStream::make($this->models->register($chain), $chat->id, new AssistantContext,
            fn (array $provider): StreamableAgentResponse => (new CustomerAgent($chat, $provider, $meter, $about, $scope))->stream($text),
            fn () => null) // Each attempt has a row of its own in the ledger.
            ->then(fn (StreamedAgentResponse $response) => Chats::keep($chat->id, $text, $response->assistantMessageId, $meter->ended()))
            ->catch(fn () => Chats::keep($chat->id, $text));

        $response = $stream->usingProtocol(new CustomerProtocol($meter, function () use ($meter, $turn): void {
            $meter->close('Broken');
            $turn->end();
        }))->toResponse(request());
        $response->headers->set('X-Accel-Buffering', 'no');

        return $response;
    }

    private function about(): string
    {
        $plugin = app(Panel::class)->getPlugin(CustomerAssistantPlugin::ID);

        return $plugin instanceof CustomerAssistantPlugin ? $plugin->subject() : 'their workspace';
    }

    /** Names are written by customers, so they are given as quoted text. */
    private function scope(Conversation $chat): string
    {
        $quote = fn (string $name): string => (string) json_encode(mb_substr($name, 0, 100), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $things = array_map(fn (array $of): string => $of['label'].' '.implode(', ', array_map($quote, $of['names'])), Things::of($chat) ?? []);

        return 'the workspace '.$quote(Workspace::query()->findOrFail($chat->workspace_id)->name).($things === [] ? '.' : ', and in it only '.implode('; ', $things).'.');
    }
}
