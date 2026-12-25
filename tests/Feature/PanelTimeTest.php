<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia;
use Sunrice\AiAssistant\Agent\Instructions;
use Sunrice\AiAssistant\Limits\UsageLimiter;
use Sunrice\AiAssistant\Models\AssistantRequest;

/** 1 January 2027, 03:00 in Jakarta, and still 31 December for the app. */
beforeEach(function () {
    config(['sunrice-admin.timezone' => 'Asia/Jakarta']);
    Carbon::setTestNow('2026-12-31 20:00:00');
    $this->user = superAdmin();
    foreach (['2026-12-31 16:59:59' => 100, '2026-12-31 17:00:00' => 7] as $at => $tokens) {
        AssistantRequest::query()->forceCreate(['user_id' => $this->user->id, 'user_name' => 'Rina', 'status' => 'ok', 'tokens_in' => $tokens, 'tokens_out' => 0, 'created_at' => $at]);
    }
});

afterEach(fn () => Carbon::setTestNow());

it('tells the assistant which day it is where the panel is', function () {
    expect(app(Instructions::class)->for($this->user, []))->toContain('Today is 2027-01-01.');
});

it('counts the tokens of the day and the month from midnight where the panel is', function () {
    $usage = app(UsageLimiter::class)->usage($this->user);

    expect($usage['today'])->toBe(['tokens' => 7, 'requests' => 1])->and($usage['month'])->toBe(['tokens' => 7, 'requests' => 1]);
    $this->artisan('ai-assistant:reset-usage', ['user' => $this->user->email])->expectsOutputToContain('1 request(s) since 2027-01-01')->assertSuccessful();
    expect(app(UsageLimiter::class)->usage($this->user)['today']['tokens'])->toBe(0);
});

it('shows and filters by the days of the panel', function () {
    $this->get('/admin/ai-assistant/usage')->assertInertia(fn (AssertableInertia $page) => $page->where('month', 'January 2027')
        ->where('days.29', ['date' => '2027-01-01', 'requests' => 1, 'tokens' => 7])->where('days.28', ['date' => '2026-12-31', 'requests' => 1, 'tokens' => 100])->etc());

    $tokens = fn (string $query): array => array_column($this->get("/admin/ai-assistant/logs?{$query}")->viewData('page')['props']['requests']['data'], 'tokens_in');
    expect($tokens('from=2027-01-01'))->toBe([7])->and($tokens('to=2026-12-31'))->toBe([100])->and($tokens('from=2026-12-31&to=2027-01-01'))->toBe([7, 100]);
});
