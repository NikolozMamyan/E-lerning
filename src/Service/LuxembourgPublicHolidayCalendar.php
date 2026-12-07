<?php

declare(strict_types=1);

namespace App\Service;

final class LuxembourgPublicHolidayCalendar
{
    // Statutory dates: https://itm.public.lu/fr/conditions-travail/conges/jours-feries.html
    private const HOLIDAYS = [
        '2026-01-01' => 'New Year\'s Day',
        '2026-04-06' => 'Easter Monday',
        '2026-05-01' => 'Labour Day',
        '2026-05-09' => 'Europe Day',
        '2026-05-14' => 'Ascension Day',
        '2026-05-25' => 'Whit Monday',
        '2026-06-23' => 'National Day',
        '2026-08-15' => 'Assumption Day',
        '2026-11-01' => 'All Saints\' Day',
        '2026-12-25' => 'Christmas Day',
        '2026-12-26' => 'Second day of Christmas',
        '2027-01-01' => 'New Year\'s Day',
        '2027-03-29' => 'Easter Monday',
        '2027-05-01' => 'Labour Day',
        '2027-05-06' => 'Ascension Day',
        '2027-05-09' => 'Europe Day',
        '2027-05-17' => 'Whit Monday',
        '2027-06-23' => 'National Day',
        '2027-08-15' => 'Assumption Day',
        '2027-11-01' => 'All Saints\' Day',
        '2027-12-25' => 'Christmas Day',
        '2027-12-26' => 'Second day of Christmas',
    ];

    /** @return array<string, string> */
    public function forPeriod(\DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $startDate = $start->format('Y-m-d');
        $endDate = $end->format('Y-m-d');

        return array_filter(
            self::HOLIDAYS,
            static fn (string $date): bool => $date >= $startDate && $date <= $endDate,
            ARRAY_FILTER_USE_KEY,
        );
    }
}
