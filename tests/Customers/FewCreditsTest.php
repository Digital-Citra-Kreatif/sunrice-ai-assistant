<?php

declare(strict_types=1);

use Sunrice\AiAssistant\Customers\Chat\CustomerAgent;
use Sunrice\AiAssistant\Customers\CreditLedger;
use Sunrice\AiAssistant\Customers\CustomerAssistantStaffPlugin;
use Sunrice\Saas\Staff\Products;

/*
 * The model of the tests costs 1 credit for 1,000 tokens in and 4 for 1,000
 * out, so that 2,000 out and what is asked can be 9.
 */
beforeEach(function () {
    $this->acme = workspaceWithAssistant();
    $this->olga = $this->acme->owner;
});

it('says it is the plan or the app that has too few credits, and not to wait for the next month', function (int $plan, int $all, string $said) {
    allow($this->olga, 'ai_credits', $plan);
    openForCustomers(['ceiling' => $all]);
    CustomerAgent::fake(fn () => throw new RuntimeException('Asked.'));
    $this->actingAs($this->olga, 'account');
    $chat = conversation($this->olga, $this->acme);

    expect(collect(ask($chat)[1])->firstWhere('type', 'data-stopped')['data'])->toBe(['why' => 'credits', 'message' => $said]);
})->with([
    'a small plan' => [5, 5000, 'This answer needs more AI credits than the plan of this workspace has in a month.'],
    'a small limit of the app' => [1000, 5, 'The assistant can\'t answer this for now.'],
]);

it('says when there are new credits, once those of the month are used', function () {
    $this->travelTo('2027-01-10 09:00');
    allow($this->olga, 'ai_credits', 1000);
    $chat = conversation($this->olga, $this->acme);
    $ledger = app(CreditLedger::class);
    $ledger->settle($ledger->hold($chat, 995), 'openrouter', 'some/model', 995_000, 0);
    CustomerAgent::fake(fn () => throw new RuntimeException('Asked.'));
    $this->actingAs($this->olga, 'account');

    expect(collect(ask($chat)[1])->firstWhere('type', 'data-stopped')['data']['message'])->toBe('There are not enough AI credits left this month. New ones come on 1 February.');
});

it('tells staff that a plan has too few credits when they save it', function (array $credits, string $assistant, bool $told) {
    $this->actingAs(superAdmin());
    $form = Products::form(null);
    $includes = array_fill_keys(array_column($form['includes'], 'key'), ['to' => 'default']);
    $values = [...$form, 'name' => 'Small', 'description' => null, 'monthly' => 1000, 'trial' => 0, 'includes' => [...$includes, 'ai_credits' => $credits, 'ai_assistant' => ['to' => $assistant]]];

    $answer = $this->post('/admin/saas/products', $values)->assertSessionHasNoErrors()->assertSessionHas('success');

    $told ? $answer->assertSessionHas('error', 'With so few AI credits a month the assistant can\'t answer. One answer needs 9 or more.') : $answer->assertSessionMissing('error');
    $this->assertDatabaseHas('saas_products', ['name' => 'Small']); // As they chose it.
})->with([
    'too few' => [['to' => 'number', 'value' => 8], 'on', true],
    'none, as nobody set them' => [['to' => 'default'], 'on', true],
    'enough' => [['to' => 'number', 'value' => 9], 'on', false],
    'unlimited' => [['to' => 'unlimited'], 'on', false],
    'without the assistant' => [['to' => 'number', 'value' => 8], 'off', false],
]);

it('tells staff so for one customer too', function (int $credits, bool $told) {
    $this->actingAs(superAdmin());

    $answer = $this->post("/admin/saas/customers/{$this->olga->id}/limits", ['key' => 'ai_credits', 'to' => 'number', 'value' => $credits, 'until' => null, 'reason' => 'To try it', 'version' => '']);

    $answer->assertSessionHasNoErrors()->assertSessionHas('success');
    $told ? $answer->assertSessionHas('error') : $answer->assertSessionMissing('error');
})->with([[8, true], [9, false]]);

it('names the least for one answer on the settings page', function () {
    $this->actingAs(staffMember(CustomerAssistantStaffPlugin::SETTINGS));
    config(['ai-assistant.customers.max_tokens_per_step' => 4000]);

    $page = $this->get('/admin/settings/ai-customers')->assertOk()->original->getData()['page']['props'];

    expect(collect($page['tiers'])->firstWhere('key', 'paid')['answer'])->toBe(17);
});
