<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers;

use Sunrice\Admin\Resources\Forms\Form;
use Sunrice\Admin\Settings\Settings;
use Sunrice\Admin\Settings\SettingsStore;
use Sunrice\AiAssistant\Agent\ModelChain;
use Sunrice\AiAssistant\Settings\AssistantSettings;

/**
 * What staff decide on Settings → AI for customers. Only kept here, and not
 * registered as a section: its page checks what belongs together, and AI
 * agents of staff can't change it.
 */
final class CustomerSettings extends Settings
{
    public bool $enabled = false;

    /** The key of the tier customers get. None until staff choose one: the default may be a free model. */
    public ?string $tier = null;

    /** Credits a month for all customers together. There is no "unlimited". */
    public ?int $ceiling = null;

    /** Days a conversation is kept after its last message. null keeps it. */
    public ?int $keepDays = 90;

    public static function key(): string
    {
        return 'ai-customers';
    }

    public static function label(): string
    {
        return 'AI for customers';
    }

    public static function form(Form $form): Form
    {
        return $form;
    }

    /**
     * Forgets what this request remembers of all settings, so that what staff
     * changed since counts: an answer can take a minute.
     */
    public static function refresh(): void
    {
        app()->forgetInstance(SettingsStore::class);
    }

    /** Whether customers can use it, as far as the app goes. */
    public static function isOn(): bool
    {
        $now = app(self::class);

        return AssistantSettings::isAllowed() && $now->enabled && $now->ceiling !== null && $now->chain() !== [];
    }

    /**
     * The chosen model and its fallbacks that can be used. Empty when none is
     * chosen, or it is no longer in the config: never another one instead.
     *
     * @return list<array{provider: string, model: string}>
     */
    public function chain(): array
    {
        $models = app(ModelChain::class);

        return $models->allowed($this->tier) ? $models->chain($this->tier) : [];
    }
}
