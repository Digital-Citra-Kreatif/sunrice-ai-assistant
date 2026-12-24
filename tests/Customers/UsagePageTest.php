<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Sunrice\AiAssistant\Customers\CreditLedger;
use Sunrice\AiAssistant\Customers\CustomerAssistantStaffPlugin;
use Symfony\Component\HttpFoundation\StreamedResponse;

beforeEach(function () {
    $this->travelTo('2027-01-10 09:00');
    $this->acme = workspaceWithAssistant();
    allow($this->acme->owner, 'ai_credits', 1000);
    config(['ai-assistant.customers.prices' => ['paid/*' => ['in' => 10, 'out' => 10]]]);
    $this->chat = conversation($this->acme->owner, $this->acme, text: 'marker-7f3a');
    site('marker-7f3a', $this->acme);
    $step = fn (int $held, string $model, int $in, ?string $error = null) => app(CreditLedger::class)->settle(app(CreditLedger::class)->hold($this->chat, $held), 'openrouter', $model, $in, 0, error: $error);
    $step(10, 'paid/model', 5000);
    $step(10, 'other/model', 20_000);
    $step(10, 'paid/model', 0, RuntimeException::class);
    app(CreditLedger::class)->hold($this->chat, 8);
    $this->props = fn (string $query = ''): array => $this->get("/admin/ai-customers{$query}")->assertOk()->original->getData()['page']['props'];
});

it('shows staff credits, cost and how it ended', function () {
    $this->actingAs(staffMember(CustomerAssistantStaffPlugin::USAGE));
    $page = ($this->props)();

    expect($page)->used->toBe(25)->held->toBe(8)->ceiling->toBe(5000)
        ->totals->toBe(['steps' => 4, 'credits' => 25, 'cost' => 0.05, 'unpriced' => 1, 'expired' => 0, 'failed' => 1, 'over' => 1])
        ->and($page['owners'])->toBe([['id' => $this->acme->owner_id, 'name' => 'Olga', 'steps' => 4, 'credits' => 25, 'cost' => 0.05, 'unpriced' => 1]])
        ->and(array_map(fn (array $row): array => [$row['owner'], $row['workspace'], $row['model'], $row['credits'], $row['status']], $page['log']['data']))->toBe([
            ['Olga', 'Acme', null, 8, 'held'], ['Olga', 'Acme', 'paid/model', 0, 'failed'], ['Olga', 'Acme', 'other/model', 20, 'settled'], ['Olga', 'Acme', 'paid/model', 5, 'settled'],
        ]);

    $this->travelTo('2027-02-10 09:00');
    expect(($this->props)())->used->toBe(0)->months->toBe(['2027-02', '2027-01'])
        ->and(($this->props)('?month=2027-01'))->used->toBe(33)->held->toBe(0)->ceiling->toBeNull()
        ->and(($this->props)('?month=1999-01')['month'])->toBe('2027-02');
});

it('is only for staff with its permission', function () {
    $this->actingAs(staffMember(CustomerAssistantStaffPlugin::SETTINGS));
    $this->get('/admin/ai-customers')->assertForbidden();
});

it('shows no text of a customer on any page of staff about them', function () {
    superAdmin();
    $pages = 0;
    foreach (Route::getRoutes()->getRoutesByName() as $name => $route) {
        // The pages of staff without an id in their address, and those of this customer.
        if (! str_starts_with($name, 'sunrice.admin.') || ! in_array('GET', $route->methods(), true)) {
            continue;
        }
        $uri = strtr($route->uri(), ['{customer}' => $this->acme->owner_id, '{workspace}' => $this->acme->id]);
        if (str_contains($uri, '{') || str_contains($uri, 'assets')) {
            continue;
        }
        $response = $this->get("/{$uri}");
        if ($response->isOk() && ! $response->baseResponse instanceof StreamedResponse) {
            $pages++;
            // Its own page in SaaS names what a workspace has: staff see that with its permission, and it comes from there.
            $name === 'sunrice.admin.saas.workspaces.show' || expect(str_contains((string) $response->getContent(), 'marker-7f3a'))->toBeFalse($name);
        }
    }
    expect($pages)->toBeGreaterThan(12);
});
