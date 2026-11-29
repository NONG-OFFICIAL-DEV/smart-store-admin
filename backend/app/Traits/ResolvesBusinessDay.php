<?php

namespace App\Traits;

use Illuminate\Support\Carbon;

/**
 * The POS Reports page's "from"/"to" query params are calendar dates in the
 * BRANCH's business day sense (Asia/Phnom_Penh, a "day" = 00:00-23:59 local)
 * — the app has no per-branch timezone column anywhere (confirmed absent),
 * and this is a single-market product, so Asia/Phnom_Penh is hardcoded
 * rather than built as a configurable per-branch setting. `created_at`
 * columns are stored in the app's default (UTC) timezone, so every report
 * query must convert the incoming local calendar date into UTC instants
 * before filtering — never compare a UTC `created_at` directly against a
 * bare "2026-11-29" string, that silently uses the DB server's own
 * timezone instead of Phnom Penh's.
 */
trait ResolvesBusinessDay
{
    public const TIMEZONE = 'Asia/Phnom_Penh';

    /**
     * @return array{0: Carbon, 1: Carbon} [UTC start-of-day, UTC end-of-day]
     */
    protected function businessDayRange(string $from, string $to): array
    {
        $start = Carbon::parse($from, self::TIMEZONE)->startOfDay()->utc();
        $end = Carbon::parse($to, self::TIMEZONE)->endOfDay()->utc();

        return [$start, $end];
    }

    protected function today(): string
    {
        return Carbon::now(self::TIMEZONE)->toDateString();
    }

    protected function isTodayIncluded(string $to): bool
    {
        return $to >= $this->today();
    }
}
