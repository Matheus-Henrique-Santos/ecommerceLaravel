<?php

namespace App\Calendar;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Banking calendar computed here, with no external service: national fixed
 * holidays, Good Friday, Carnival Monday and Tuesday and Corpus Christi
 * (dates moved by Easter, Gregorian computus). Same rules as calendario-api
 * with calendar=banking and no state; 24/12 and 31/12 stay business days,
 * as in the ANBIMA calendar.
 */
final class LocalBusinessDays implements BusinessDays
{
    /** @var array<int, array<string, true>> */
    private array $holidays = [];

    public function isBusinessDay(CarbonInterface $date): bool
    {
        $day = self::day($date);

        return ! $day->isWeekend() && ! isset($this->holidaysOf($day->year)[$day->format('m-d')]);
    }

    public function nextBusinessDay(CarbonInterface $date): CarbonImmutable
    {
        $day = self::day($date);

        while (! $this->isBusinessDay($day)) {
            $day = $day->addDay();
        }

        return $day;
    }

    public function add(CarbonInterface $date, int $days): CarbonImmutable
    {
        if ($days < 0) {
            throw new InvalidArgumentException('Only forward business days are supported.');
        }

        $day = self::day($date);

        while ($days > 0) {
            $day = $day->addDay();

            if ($this->isBusinessDay($day)) {
                $days--;
            }
        }

        return $day;
    }

    /**
     * @return array<string, true> "MM-DD" of the year's holidays
     */
    public function holidaysOf(int $year): array
    {
        if (isset($this->holidays[$year])) {
            return $this->holidays[$year];
        }

        $fixed = ['01-01', '04-21', '05-01', '09-07', '10-12', '11-02', '11-15', '12-25'];

        if ($year >= 2024) {
            $fixed[] = '11-20'; // Lei 14.759/2023
        }

        $easter = self::easter($year);

        $movable = [
            $easter->subDays(48), // Carnival Monday
            $easter->subDays(47), // Carnival Tuesday
            $easter->subDays(2),  // Good Friday
            $easter->addDays(60), // Corpus Christi
        ];

        $days = array_fill_keys($fixed, true);

        foreach ($movable as $day) {
            $days[$day->format('m-d')] = true;
        }

        return $this->holidays[$year] = $days;
    }

    /**
     * Easter Sunday (anonymous Gregorian algorithm).
     */
    public static function easter(int $year): CarbonImmutable
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = (($h + $l - 7 * $m + 114) % 31) + 1;

        return CarbonImmutable::create($year, $month, $day, 0, 0, 0, self::TIMEZONE);
    }

    private static function day(CarbonInterface $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date->copy()->setTimezone(self::TIMEZONE)->toDateString(), self::TIMEZONE);
    }
}
