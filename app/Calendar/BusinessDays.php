<?php

namespace App\Calendar;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Brazilian banking business days (the calendar boletos follow): weekends,
 * national holidays, Carnival Monday and Tuesday and Corpus Christi are
 * closed. Dates are calendar days in America/Sao_Paulo; the time of the
 * input is ignored and results start at midnight in that zone.
 */
interface BusinessDays
{
    public const TIMEZONE = 'America/Sao_Paulo';

    public function isBusinessDay(CarbonInterface $date): bool;

    /**
     * The date itself when it is a business day, otherwise the next one
     * (where a boleto due on a holiday can still be paid).
     */
    public function nextBusinessDay(CarbonInterface $date): CarbonImmutable;

    /**
     * The n-th business day after the date (n ≥ 0).
     */
    public function add(CarbonInterface $date, int $days): CarbonImmutable;
}
