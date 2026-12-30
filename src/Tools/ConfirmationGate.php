<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Tools that need `confirm: true` (cancelling an order, a refund, switching
 * a store module…) run only after the admin pressed Confirm on the card
 * the chat shows for that exact call. The model can't confirm for them:
 * a call with confirm: true and no approval goes through without it, so
 * the tool asks again.
 *
 * A Confirm is good for one run. The cards are in the cache, which can't
 * promise that when two requests come together, so the run is claimed in
 * the database first (claim()): one insert wins, whatever cache the app has.
 */
final class ConfirmationGate
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const CANCELLED = 'cancelled';

    public const USED = 'used';

    /** It ran after the Confirm and failed. It never runs again by itself. */
    public const FAILED = 'failed';

    /** The claims, one row per confirmed card that ran. */
    public const TABLE = 'ai_assistant_confirmations';

    /**
     * A card for this call, waiting for the admin.
     *
     * @param  array<string, mixed>  $arguments
     * @param  list<array{name: string, code: string, new: list<string>}>|null  $code  what it puts on the site, for the card to show
     * @param  array{action?: string, trash?: true}  $button  what the card's button says (ConfirmLabel::button())
     * @return array{id: string, tool: string, what: string, title?: string, status: string, code?: bool, undoable?: bool, action?: string, trash?: bool}
     */
    public function request(Authenticatable $user, string $tool, array $arguments, string $what, ?string $title = null, ?array $code = null, array $button = []): array
    {
        // Asked again (the call without confirm) after the admin pressed Confirm: the approval stands.
        $existing = $this->cardFor($user, $tool, $arguments);
        if ($existing !== null && $existing['status'] === self::APPROVED) {
            return $existing;
        }
        // One card for a call that still waits; a new one, with its own Confirm, once that was answered.
        $id = $existing !== null && $existing['status'] === self::PENDING ? $existing['id'] : bin2hex(random_bytes(20));
        $card = ['id' => $id, 'tool' => $tool, 'what' => $what, 'title' => $title ?? $what, 'status' => self::PENDING, ...$button, ...($code === null ? [] : ['code' => true]),
            // Said before the Confirm: a change of this tool has no Undo.
            ...(app(ToolPolicy::class)->irreversible($tool) ? ['undoable' => false] : [])];
        $this->put($user, $card);
        // Read by the page itself (code()): a tool's answer is masked, and goes to the model.
        $code === null || Cache::put(self::key($user, $id).':code', $code, self::expiry());
        Cache::put(self::key($user, $id).':call', $arguments, self::expiry());
        Cache::put(self::callKey($user, $tool, $arguments), $id, self::expiry());

        return $card;
    }

    /**
     * The call the admin just confirmed for this tool, still unused, when
     * the model repeats it with other arguments (a "locale" or date added)
     * in the turn after Confirm: given back, so the model repeats exactly
     * that call instead of the admin getting a second card.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>|null
     */
    public function confirmedOther(Authenticatable $user, string $tool, array $arguments): ?array
    {
        $id = Cache::get(self::approvedKey($user).':last');
        $card = is_string($id) ? $this->find($user, $id) : null;
        if ($card === null || $card['tool'] !== $tool || $card['status'] !== self::APPROVED || $card['id'] === ($this->cardFor($user, $tool, $arguments)['id'] ?? null)) {
            return null;
        }
        $call = Cache::get(self::key($user, $card['id']).':call');

        return is_array($call) ? $call : null;
    }

    /**
     * The card, if it's the admin's.
     *
     * @return array{id: string, tool: string, what: string, title?: string, status: string, code?: bool, undoable?: bool, action?: string, trash?: bool}|null
     */
    public function find(Authenticatable $user, string $id): ?array
    {
        $card = Cache::get(self::key($user, $id));

        if (! is_array($card) || ! isset($card['id'], $card['tool'], $card['what'], $card['status'])) {
            return null;
        }
        // The claim is what counts, also when the cache still says approved.
        if ($card['status'] === self::APPROVED && $this->claims()->useWritePdo()->where('id', $card['id'])->exists()) {
            $card['status'] = self::USED;
        }

        return $card;
    }

    /**
     * The code that a card is about, whole and as it will be saved.
     *
     * @return list<array{name: string, code: string, new: list<string>}>|null
     */
    public function code(Authenticatable $user, string $id): ?array
    {
        $code = Cache::get(self::key($user, $id).':code');

        return is_array($code) ? array_values($code) : null;
    }

    /**
     * The call with code that the admin just confirmed for this tool. It runs
     * as the card showed it, however the model repeats it.
     *
     * @return array{card: array{id: string, tool: string, what: string, title?: string, status: string}, arguments: array<string, mixed>}|null
     *
     * @throws ToolRefusal when another request runs it already
     */
    public function consumeCode(Authenticatable $user, string $tool): ?array
    {
        $id = Cache::get(self::approvedKey($user).':last');
        $card = is_string($id) ? Cache::get(self::key($user, $id)) : null;
        $call = ($card['code'] ?? false) === true && $card['tool'] === $tool ? Cache::get(self::key($user, $id).':call') : null;

        return is_array($call) ? $this->consume($user, $tool, $call) : null;
    }

    /**
     * The admin's answer on the card: approve or cancel a card still waiting.
     *
     * @return array{id: string, tool: string, what: string, title?: string, status: string}|null
     */
    public function answer(Authenticatable $user, string $id, bool $approve): ?array
    {
        $card = $this->find($user, $id);
        if ($card === null || $card['status'] !== self::PENDING) {
            return $card;
        }
        $card['status'] = $approve ? self::APPROVED : self::CANCELLED;
        $this->put($user, $card);
        if ($approve) {
            // The chat follows a Confirm with "Confirmed, go ahead.": that message needs no topic check (justApproved()).
            Cache::put(self::approvedKey($user), true, now()->addMinutes(5));
            Cache::put(self::approvedKey($user).':last', $card['id'], now()->addMinutes(5));
        }

        return $card;
    }

    /**
     * Whether the admin just pressed Confirm on a card (once: it is cleared).
     * Any other message ends that Confirm's turn (confirmedOther()).
     */
    public function justApproved(Authenticatable $user): bool
    {
        $approved = (bool) Cache::pull(self::approvedKey($user));
        if (! $approved) {
            Cache::forget(self::approvedKey($user).':last');
        }

        return $approved;
    }

    /**
     * The call the admin approved, if it is this one (empty arguments the
     * model added aside): its card, and its arguments as the card showed
     * them, which are what runs. The approval is used up before anything
     * runs, and stays so whatever happens next.
     *
     * @param  array<string, mixed>  $arguments
     * @return array{card: array{id: string, tool: string, what: string, title?: string, status: string}, arguments: array<string, mixed>}|null
     *
     * @throws ToolRefusal when another request runs it already
     */
    public function consume(Authenticatable $user, string $tool, array $arguments): ?array
    {
        $card = $this->cardFor($user, $tool, $arguments);
        if ($card === null || $card['status'] !== self::APPROVED) {
            return null;
        }
        if (! $this->claim($card['id'])) {
            throw new ToolRefusal('Not run again: this confirmed call already runs, or ran, in another request. Look at the current state and tell the admin what it is. If it is still needed, they can ask for it again and get a new card.');
        }
        $card['status'] = self::USED;
        $this->put($user, $card);
        $call = Cache::get(self::key($user, $card['id']).':call');

        return ['card' => $card, 'arguments' => is_array($call) ? $call : $arguments];
    }

    /**
     * What ran after the Confirm failed: its card says so.
     *
     * @param  array{id: string, tool: string, what: string, title?: string, status: string}  $card
     */
    public function failed(Authenticatable $user, array $card): void
    {
        $this->put($user, [...$card, 'status' => self::FAILED]);
    }

    /** Deletes claims whose card is long gone from the cache. */
    public function prune(): void
    {
        $this->claims()->where('created_at', '<', self::expiry(-1)->subDay())->delete();
    }

    /** Takes a card's one run: true for the first, false for everyone after. */
    private function claim(string $id): bool
    {
        return $this->claims()->insertOrIgnore(['id' => $id, 'created_at' => now()]) === 1;
    }

    private function claims(): Builder
    {
        return DB::table(self::TABLE);
    }

    /**
     * The last card for exactly this call.
     *
     * @param  array<string, mixed>  $arguments
     * @return array{id: string, tool: string, what: string, title?: string, status: string}|null
     */
    private function cardFor(Authenticatable $user, string $tool, array $arguments): ?array
    {
        $id = Cache::get(self::callKey($user, $tool, $arguments));

        return is_string($id) ? $this->find($user, $id) : null;
    }

    /** Whether a tool's error asks for confirm: true. */
    public static function asksToConfirm(?string $error): bool
    {
        return $error !== null && stripos($error, 'confirm: true') !== false;
    }

    /**
     * The same call gets the same key: the tool and its arguments, without
     * confirm or empty ones (null, "": as if left out), keys sorted.
     *
     * @param  array<string, mixed>  $arguments
     */
    private static function callKey(Authenticatable $user, string $tool, array $arguments): string
    {
        unset($arguments['confirm']);
        $arguments = array_filter($arguments, fn (mixed $value): bool => $value !== null && $value !== '');

        return self::key($user, 'call:'.sha1($tool.'|'.json_encode(self::sorted($arguments), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
    }

    private static function sorted(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::sorted(...), $value);
    }

    /** @param  array{id: string, tool: string, what: string, title?: string, status: string}  $card */
    private function put(Authenticatable $user, array $card): void
    {
        Cache::put(self::key($user, $card['id']), $card, self::expiry());
    }

    /** When a card asked for now expires (or, with -1, when one that expires now was asked for). */
    private static function expiry(int $direction = 1): CarbonInterface
    {
        return now()->addMinutes($direction * max(1, (int) config('ai-assistant.tools.confirm_minutes', 30)));
    }

    private static function approvedKey(Authenticatable $user): string
    {
        return 'ai-assistant:confirmed:'.$user->getAuthIdentifier();
    }

    private static function key(Authenticatable $user, string $id): string
    {
        return 'ai-assistant:confirm:'.$user->getAuthIdentifier().':'.$id;
    }
}
