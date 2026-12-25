<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Customers;

use Illuminate\Support\Facades\DB;
use Sunrice\Admin\Panel;
use Sunrice\Saas\Facades\Saas;
use Sunrice\Saas\Limits\Override;
use Sunrice\Saas\Plans\Product;

/**
 * Tells staff, next to "Saved.", that what they just gave has the assistant
 * but too few credits a month for one answer. It stays as they chose it.
 *
 * @internal
 */
final class TooFewCredits
{
    public static function inPlan(Product $plan): void
    {
        if ($plan->wasRecentlyCreated || $plan->wasChanged('includes')) {
            $has = Saas::for(null)->with($plan->includes);
            self::tell($has[AiCustomers::FEATURE] === 1, $has[CreditLedger::AMOUNT]);
        }
    }

    /** What staff decided for one customer. */
    public static function forOne(Override $own): void
    {
        if (in_array($own->key, [AiCustomers::FEATURE, CreditLedger::AMOUNT], true)) {
            $has = Saas::for(app(Panel::class)->getUserModel()::query()->find($own->user_id));
            self::tell($has->allows(AiCustomers::FEATURE), $has->limit(CreditLedger::AMOUNT));
        }
    }

    private static function tell(bool $assistant, ?int $credits): void
    {
        $needs = Credits::forAnAnswer(app(CustomerSettings::class)->chain());
        if ($assistant && $credits !== null && $needs !== null && $credits < $needs && request()->hasSession()) {
            DB::afterCommit(fn () => session()->flash('error', __('With so few AI credits a month the assistant can\'t answer. One answer needs :count or more.', ['count' => $needs])));
        }
    }
}
