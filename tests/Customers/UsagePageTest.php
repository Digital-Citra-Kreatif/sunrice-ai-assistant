<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Sunrice\Admin\Panel;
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

    expect($page)->currency->toBe('USD')->used->toBe(25)->held->toBe(8)->ceiling->toBe(5000)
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

it('is not there, nor in the menu, until its tables are', function () {
    $this->actingAs($staff = staffMember(CustomerAssistantStaffPlugin::USAGE));
    $menu = fn (): bool => str_contains((string) json_encode(app(Panel::class)->navigationFor($staff)), 'ai-customers');
    expect($menu())->toBeTrue();
    Schema::partialMock()->shouldReceive('hasTable')->andReturnUsing(fn (string $table): bool => ! str_starts_with($table, 'ai_customer'));

    expect($menu())->toBeFalse();
    $this->get('/admin/ai-customers')->assertNotFound();
});

it('finds a month by an index, and works without it', function () {
    $this->actingAs(staffMember(CustomerAssistantStaffPlugin::USAGE));
    $before = ($this->props)();
    $plan = fn (): string => (string) json_encode(DB::select('explain query plan select * from ai_customer_requests where month = ? order by id desc limit 50', ['2027-01']));
    $indexed = fn (): bool => str_contains($plan(), 'ai_customer_requests_month_id_index');
    DB::getDriverName() !== 'sqlite' || expect($indexed())->toBeTrue();

    $migration = require dirname(__DIR__, 2).'/database/migrations/2026_12_25_000003_add_month_index_to_ai_customer_requests.php';
    DB::getDriverName() !== 'sqlite' || $migration->down(); // MariaDB would end the transaction of the test.
    expect(($this->props)())->toEqual($before);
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
