<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\LuxembourgPublicHolidayCalendar;
use PHPUnit\Framework\TestCase;

final class LuxembourgPublicHolidayCalendarTest extends TestCase
{
    /** @dataProvider yearlyDates */
    public function testRequestedYearsHaveElevenStatutoryHolidays(int $year, string $easterMonday, string $ascension, string $whitMonday): void
    {
        $holidays = (new LuxembourgPublicHolidayCalendar())->forPeriod(
            new \DateTimeImmutable($year.'-01-01'),
            new \DateTimeImmutable($year.'-12-31'),
        );

        self::assertCount(11, $holidays);
        self::assertSame('Easter Monday', $holidays[$easterMonday]);
        self::assertSame('Ascension Day', $holidays[$ascension]);
        self::assertSame('Whit Monday', $holidays[$whitMonday]);
        self::assertSame('National Day', $holidays[$year.'-06-23']);
        self::assertSame('Christmas Day', $holidays[$year.'-12-25']);
    }

    public static function yearlyDates(): array
    {
        return [
            [2026, '2026-04-06', '2026-05-14', '2026-05-25'],
            [2027, '2027-03-29', '2027-05-06', '2027-05-17'],
        ];
    }

    public function testWeekendHolidaysRemainOnTheirActualDates(): void
    {
        $holidays = (new LuxembourgPublicHolidayCalendar())->forPeriod(
            new \DateTimeImmutable('2027-05-01'),
            new \DateTimeImmutable('2027-05-10'),
        );

        self::assertSame(['2027-05-01', '2027-05-06', '2027-05-09'], array_keys($holidays));
    }

    public function testPeriodBoundariesAreInclusiveAcrossYears(): void
    {
        $holidays = (new LuxembourgPublicHolidayCalendar())->forPeriod(
            new \DateTimeImmutable('2026-12-25'),
            new \DateTimeImmutable('2027-01-01'),
        );

        self::assertSame(['2026-12-25', '2026-12-26', '2027-01-01'], array_keys($holidays));
    }

    /** @dataProvider excludedDates */
    public function testDatesOutsideTheStatutoryCalendarAreExcluded(string $date): void
    {
        $day = new \DateTimeImmutable($date);

        self::assertSame([], (new LuxembourgPublicHolidayCalendar())->forPeriod($day, $day));
    }

    public static function excludedDates(): array
    {
        return [
            'Good Friday 2026' => ['2026-04-03'],
            'Good Friday 2027' => ['2027-03-26'],
            'Christmas Eve 2026' => ['2026-12-24'],
            'Christmas Eve 2027' => ['2027-12-24'],
            'no automatic Monday shift in 2026' => ['2026-05-11'],
            'no automatic Monday shift in 2027' => ['2027-05-10'],
            'outside configured years' => ['2028-01-01'],
        ];
    }
}
