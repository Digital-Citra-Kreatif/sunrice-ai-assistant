<?php

declare(strict_types=1);

namespace Sunrice\AiAssistant\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Sunrice\Admin\Ai\AiUpload;

/**
 * The days of the panel, in its own time zone (`sunrice-admin.timezone`, else
 * the app's). The tables keep times in the app's zone, so a moment to compare
 * with them goes through stored().
 */
final class PanelTime
{
    public static function now(): CarbonImmutable
    {
        return self::of(now());
    }

    public static function of(CarbonInterface $moment): CarbonImmutable
    {
        return CarbonImmutable::instance($moment)->setTimezone(AiUpload::timezone());
    }

    /** The start of a day given as "2026-12-25". */
    public static function day(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date, AiUpload::timezone());
    }

    public static function stored(CarbonImmutable $moment): CarbonImmutable
    {
        return $moment->setTimezone(now()->getTimezone());
    }

    /** When today began. */
    public static function startOfDay(): CarbonImmutable
    {
        return self::stored(self::now()->startOfDay());
    }

    /** When this month began. */
    public static function startOfMonth(): CarbonImmutable
    {
        return self::stored(self::now()->startOfMonth());
    }
}
