<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers\Http;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Ai\Models\Conversation as LaravelConversation;
use Sunrice\AiAssistant\Customers\Changes\Card;
use Sunrice\AiAssistant\Customers\Chat\Chats;
use Sunrice\AiAssistant\Customers\Chat\NotNow;
use Sunrice\AiAssistant\Customers\Chat\Things;
use Sunrice\AiAssistant\Customers\Chat\Turn;
use Sunrice\AiAssistant\Customers\Cleanup;
use Sunrice\AiAssistant\Customers\Companies;
use Sunrice\AiAssistant\Customers\Conversation;
use Sunrice\AiAssistant\Customers\CreditLedger;
use Sunrice\AiAssistant\Customers\CustomerSettings;
use Sunrice\AiAssistant\Customers\EightQuestions;
use Sunrice\AiAssistant\Customers\Refusal;
use Sunrice\Saas\Facades\Saas;
use Sunrice\Saas\Workspaces\Workspace;

/** The chats of who is signed in. Whatever isn't theirs, or no longer is, isn't there. */
final readonly class ChatsController
{
    public function __construct(private Chats $chats, private EightQuestions $questions) {}

    public function index(Request $request): Response
    {
        return $this->page($request->user(), null);
    }

    public function show(Request $request, string $chat): Response
    {
        return $this->page($request->user(), $this->chats->find($request->user(), $chat) ?? abort(404));
    }

    /** What a new chat in a workspace can be about. */
    public function things(Request $request, int $workspace): JsonResponse
    {
        $this->mayStart($this->draft($request, $workspace, null));
        $search = $request->query('search');

        return response()->json(['things' => Things::in($workspace, is_string($search) ? mb_substr(trim($search), 0, 100) : '')]);
    }

    /** A chat, with the workspace and things it is held to from then on. */
    public function store(Request $request): JsonResponse
    {
        $values = $request->validate([
            'workspace' => ['required', 'integer'],
            'things' => ['present', 'nullable', 'array', 'min:1', 'max:20'],
            'things.*' => ['array', 'list', 'min:1', 'max:'.Things::MOST],
            'things.*.*' => ['required', 'max:191', fn (string $name, mixed $id, callable $fail) => is_int($id) || is_string($id) || $fail(__('Not found.'))],
        ]);
        $chat = $this->draft($request, (int) $values['workspace'], $values['things'] === null ? null : array_map(fn (array $ids): array => array_values(array_unique($ids)), $values['things']));
        $this->mayStart($chat);
        Turn::count($chat->user_id, 'chat');
        $chat->save();

        return response()->json(['id' => $chat->id, 'scope' => $this->scope($chat)], 201);
    }

    public function destroy(Request $request, string $chat, Cleanup $cleanup): JsonResponse
    {
        $found = $this->chats->find($request->user(), $chat) ?? abort(404);
        $cleanup->delete(Conversation::query()->whereKey($found->id));

        return response()->json(['deleted' => true]);
    }

    private function page(Authenticatable $user, ?Conversation $chat): Response
    {
        CustomerSettings::refresh();
        $chain = app(CustomerSettings::class)->chain();
        $closed = $chat === null ? null : $this->questions->ask($user, $chat);

        return Inertia::render('AiCustomers/Chat', [
            'me' => $user->getAuthIdentifier(),
            'chats' => fn (): array => $this->chats->of($user),
            'chat' => $chat === null ? null : [
                'id' => $chat->id,
                'title' => (string) LaravelConversation::query()->whereKey($chat->id)->value('title'),
                'scope' => $this->scope($chat),
                'messages' => array_map(fn (array $message): array => [...$message, 'cards' => array_map(fn (Card $card): array => $card->toCard(), $message['cards'])], Chats::messages($chat->id)),
                'closed' => $closed?->message(),
            ],
            'workspaces' => $workspaces = $this->usable($user),
            'on' => CustomerSettings::isOn(),
            'owns' => Workspace::query()->where('owner_id', $user->getAuthIdentifier())->exists(),
            'companies' => Companies::behind($chain),
            'free' => Companies::haveFree($chain),
            'credits' => fn (): ?array => $this->credits($user, $chat === null ? array_column($workspaces, 'id') : [$chat->workspace_id]),
        ]);
    }

    /** @return array{workspace: string, things: list<array{label: string, names: list<string>}>|null} */
    private function scope(Conversation $chat): array
    {
        return ['workspace' => Workspace::query()->findOrFail($chat->workspace_id)->name, 'things' => Things::of($chat)];
    }

    /** @return list<array{id: int, name: string}> where they can start a chat now */
    private function usable(Authenticatable $user): array
    {
        $on = DB::table('ai_customer_workspaces')->join('saas_workspaces', 'saas_workspaces.id', '=', 'ai_customer_workspaces.workspace_id')
            ->whereColumn('saas_workspaces.owner_id', 'ai_customer_workspaces.enabled_by')->select('saas_workspaces.id');
        $found = Workspace::query()->accessibleTo($user)->whereIn('id', $on)->orderBy('name')->orderBy('id')->limit(100)->get()
            ->filter(fn (Workspace $workspace): bool => $this->questions->ask($user, new Conversation(['user_id' => $user->getAuthIdentifier(), 'workspace_id' => $workspace->id, 'things' => null])) === null);

        return array_values($found->map(fn (Workspace $workspace): array => ['id' => $workspace->id, 'name' => $workspace->name])->all());
    }

    /**
     * For the owner, who pays. Members don't see what the plan of the owner has.
     *
     * @param  list<int>  $workspaces
     * @return array{used: int, limit: int|null}|null
     */
    private function credits(Authenticatable $user, array $workspaces): ?array
    {
        $own = Workspace::query()->with('owner')->where('owner_id', $user->getAuthIdentifier())->whereKey($workspaces)->first();

        return $own === null ? null : ['used' => app(CreditLedger::class)->used($own->owner_id, now()), 'limit' => Saas::for($own->owner)->limit(CreditLedger::AMOUNT)];
    }

    /** @param  array<string, list<int|string>>|null  $things */
    private function draft(Request $request, int $workspace, ?array $things): Conversation
    {
        return new Conversation(['id' => (string) Str::uuid7(), 'user_id' => $request->user()?->getAuthIdentifier(), 'workspace_id' => $workspace, 'things' => $things]);
    }

    /** @throws NotNow */
    private function mayStart(Conversation $chat): void
    {
        $why = $this->questions->ask(request()->user(), $chat);
        abort_if(in_array($why, [Refusal::NotFound, Refusal::Role, Refusal::Things], true), 404);
        $why === null || throw NotNow::refused($why);
    }
}
