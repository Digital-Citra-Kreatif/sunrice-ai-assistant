<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Tools;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Cache;

/**
 * Tools that need `confirm: true` (cancelling an order, a refund, switching
 * a store module…) run only after the admin pressed Confirm on the card
 * the chat shows for that exact call. The model can't confirm for them:
 * a call with confirm: true and no approval goes through without it, so
 * the tool asks again.
 */
final class ConfirmationGate
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const CANCELLED = 'cancelled';

    public const USED = 'used';

    /**
     * A card for this call, waiting for the admin.
     *
     * @param  array<string, mixed>  $arguments
     * @return array{id: string, tool: string, what: string, title?: string, status: string}
     */
    public function request(Authenticatable $user, string $tool, array $arguments, string $what, ?string $title = null): array
    {
        $card = ['id' => self::id($tool, $arguments), 'tool' => $tool, 'what' => $what, 'title' => $title ?? $what, 'status' => self::PENDING];
        // Asked again (the call without confirm) after the admin pressed Confirm: the approval stands.
        $existing = $this->find($user, $card['id']);
        if ($existing !== null && $existing['status'] === self::APPROVED) {
            return $existing;
        }
        $this->put($user, $card);
        Cache::put(self::key($user, $card['id']).':call', $arguments, now()->addMinutes(max(1, (int) config('ai-assistant.tools.confirm_minutes', 30))));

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
        if ($card === null || $card['tool'] !== $tool || $card['status'] !== self::APPROVED || $card['id'] === self::id($tool, $arguments)) {
            return null;
        }
        $call = Cache::get(self::key($user, $card['id']).':call');

        return is_array($call) ? $call : null;
    }

    /**
     * The card, if it's the admin's.
     *
     * @return array{id: string, tool: string, what: string, title?: string, status: string}|null
     */
    public function find(Authenticatable $user, string $id): ?array
    {
        $card = Cache::get(self::key($user, $id));

        return is_array($card) && isset($card['id'], $card['tool'], $card['what'], $card['status']) ? $card : null;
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
     * model added aside): its arguments as the card showed them, which are
     * what runs. The approval is used up.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>|null
     */
    public function consume(Authenticatable $user, string $tool, array $arguments): ?array
    {
        $card = $this->find($user, self::id($tool, $arguments));
        if ($card === null || $card['status'] !== self::APPROVED) {
            return null;
        }
        $card['status'] = self::USED;
        $this->put($user, $card);
        $call = Cache::get(self::key($user, $card['id']).':call');

        return is_array($call) ? $call : $arguments;
    }

    /** Whether a tool's error asks for confirm: true. */
    public static function asksToConfirm(?string $error): bool
    {
        return $error !== null && stripos($error, 'confirm: true') !== false;
    }

    /**
     * The same call gets the same id: the tool and its arguments, without
     * confirm or empty ones (null, "": as if left out), keys sorted.
     *
     * @param  array<string, mixed>  $arguments
     */
    public static function id(string $tool, array $arguments): string
    {
        unset($arguments['confirm']);
        $arguments = array_filter($arguments, fn (mixed $value): bool => $value !== null && $value !== '');

        return sha1($tool.'|'.json_encode(self::sorted($arguments), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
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
        Cache::put(self::key($user, $card['id']), $card, now()->addMinutes(max(1, (int) config('ai-assistant.tools.confirm_minutes', 30))));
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
