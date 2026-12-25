<?php

declare(strict_types=1);

use Inertia\Testing\AssertableInertia;
use Sunrice\AiAssistant\Agent\StoreAssistant;
use Sunrice\AiAssistant\Permissions;
use Sunrice\AiAssistant\Settings\AssistantSettings;

function switchAssistant(bool $on): void
{
    app(AssistantSettings::class)->fill(['enabled' => $on])->save();
}

/** What the assistant answers to a message. */
function answerTo(string $message): string
{
    return streamedText(test()->post('/admin/ai-assistant/chat', chatBody($message))->assertOk()->streamedContent());
}

it('is on in a store that never saved the setting', function () {
    StoreAssistant::fake(['Hello!']);
    admin(Permissions::USE);

    expect(AssistantSettings::isOn())->toBeTrue()->and(answerTo('Hello'))->toBe('Hello!');
});

it('takes no messages while staff switched it off, and keeps the chats', function () {
    StoreAssistant::fake(['Hello!', 'Again!']);
    $user = admin(Permissions::USE);
    answerTo('Hello');
    $chat = $this->getJson('/admin/ai-assistant/conversations')->json('conversations.0.id');

    switchAssistant(false);

    expect(answerTo('Are you there?'))->toBe('The AI assistant is switched off for this store.');
    $this->get("/admin/ai-assistant/c/{$chat}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('enabled', false)->where('settingsUrl', null)->has('conversation.messages', 2));

    $user->givePermissionTo(Permissions::SWITCH);
    $this->get('/admin/ai-assistant')->assertInertia(fn (AssertableInertia $page) => $page->where('settingsUrl', '/admin/settings/ai-assistant'));

    switchAssistant(true);
    expect(answerTo('And now?'))->toBe('Again!');
});

it('stays off when the config says so, whatever the setting', function () {
    config(['ai-assistant.enabled' => false]);
    StoreAssistant::fake(['x']);
    admin(Permissions::USE, Permissions::SWITCH);
    switchAssistant(true);

    expect(answerTo('Hello'))->toBe('The AI assistant is switched off for this store.')
        ->and(AssistantSettings::warning())->toContain('switched off in the setup of this site');
    $this->get('/admin/ai-assistant')->assertInertia(fn (AssertableInertia $page) => $page->where('enabled', false)->where('settingsUrl', null));
    StoreAssistant::assertNeverPrompted();
});

it('is switched in Settings, only with the permission for it', function () {
    admin(Permissions::USE, Permissions::LOGS);
    $this->put('/admin/settings/ai-assistant', ['enabled' => false])->assertForbidden();
    expect(AssistantSettings::isOn())->toBeTrue();

    admin(Permissions::SWITCH);
    $this->get('/admin/settings/ai-assistant')->assertOk();
    $this->put('/admin/settings/ai-assistant', ['enabled' => false])->assertRedirect()->assertSessionHasNoErrors();
    expect(AssistantSettings::isOn())->toBeFalse();
});

it('has every new text in Indonesian', function () {
    app()->setLocale('id');
    $root = dirname(__DIR__, 2);
    $files = ['src/Changes/Undo.php', 'src/Settings/AssistantSettings.php', 'resources/js/pages/Chat.tsx', 'resources/js/pages/Private.tsx', 'resources/js/components/Answer.tsx', 'resources/js/components/ConfirmationCard.tsx'];
    $code = str_replace("\\'", "'", implode('', array_map(fn (string $file): string => (string) file_get_contents("{$root}/{$file}"), $files)));

    foreach (json_decode((string) file_get_contents("{$root}/lang/id.json"), true, flags: JSON_THROW_ON_ERROR) as $english => $indonesian) {
        expect($code)->toContain($english)->and(__($english))->toBe($indonesian)->not->toBe($english);
    }
});
