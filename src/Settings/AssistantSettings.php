<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Settings;

use Sunrice\Admin\Resources\Forms\Form;
use Sunrice\Admin\Resources\Forms\Toggle;
use Sunrice\Admin\Settings\Settings;

/**
 * Settings → AI assistant: whether staff can use it, on until someone
 * switches it off. `ai-assistant.enabled` in the config wins when false.
 */
final class AssistantSettings extends Settings
{
    public bool $enabled = true;

    public static function key(): string
    {
        return 'ai-assistant';
    }

    public static function label(): string
    {
        return 'AI assistant';
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Toggle::make('enabled')->label('Staff can use the AI assistant')
                ->help('When it is off, nobody can send it a message. Chats, the log and Undo stay.'),
        ]);
    }

    public static function warning(): ?string
    {
        return self::isAllowed() ? null : __('The AI assistant is switched off in the setup of this site. The switch below only works once your developer turns it on there.');
    }

    public static function isOn(): bool
    {
        return self::isAllowed() && app(self::class)->enabled;
    }

    /** Whether the switch in the admin counts at all. */
    public static function isAllowed(): bool
    {
        return (bool) config('ai-assistant.enabled', true);
    }
}
