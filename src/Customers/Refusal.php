<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers;

/** Why somebody can't use the assistant in a conversation now: the first of the eight questions that is answered with no. */
enum Refusal
{
    /** 1. AI_ASSISTANT_ENABLED */
    case Setup;
    /** 2. The switch of staff, a model that works and a limit */
    case App;
    /** 3. The plan of the owner */
    case Plan;
    /** 4. The switch of the workspace, turned on by its owner of now */
    case Workspace;
    /** 5. The owner, or everyone in the workspace */
    case Others;
    /** 6. A role in the workspace, which is active */
    case Role;
    /** 7. All chosen things are there, and visible to them */
    case Things;
    /** 8. Nobody uses the panel as somebody else */
    case Impersonated;
    /** Not theirs, or not there. */
    case NotFound;

    /** For the person who asked. */
    public function message(): string
    {
        return match ($this) {
            self::Setup, self::App => __('The assistant is off for now. You can still read your chats.'),
            self::Plan => __('The plan of this workspace does not include the assistant.'),
            self::Workspace => __('The assistant is off in this workspace. Ask the owner.'),
            self::Others => __('Only the owner can use the assistant in this workspace.'),
            self::Role, self::Things => __('This chat can no longer be used. Start a new one.'),
            self::Impersonated => __('Chats with the assistant are private.'),
            self::NotFound => __('Not found.'),
        };
    }
}
