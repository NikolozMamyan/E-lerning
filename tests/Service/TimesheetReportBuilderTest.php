<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\TimesheetEmployee;
use App\Entity\TimesheetRequest;
use App\Service\LuxembourgPublicHolidayCalendar;
use App\Service\TimesheetReportBuilder;
use PHPUnit\Framework\TestCase;

final class TimesheetReportBuilderTest extends TestCase
{
    public function testWorkingDaysExcludeAbsencesAndHolidaysAndKeepHalfDays(): void
    {
        $request = $this->request('2026-12', 1);
        $request->submit([
            ['date' => '2026-12-25', 'activity' => 'holiday', 'hours' => 0.0, 'days' => 1.0],
            ['date' => '2026-12-03', 'activity' => 'sick', 'hours' => 0.0, 'days' => 1.0],
            ['date' => '2026-12-02', 'activity' => 'leave', 'hours' => 0.0, 'days' => 0.5],
            ['date' => '2026-12-01', 'activity' => 'work', 'hours' => 4.0, 'days' => 0.5],
        ], null);
        (new \ReflectionProperty(TimesheetRequest::class, 'submittedAt'))->setValue($request, new \DateTimeImmutable('2026-12-08 23:30:00 UTC'));

        $report = $this->builder()->build($request);

        self::assertSame(4.0, $report['total']);
        self::assertSame(0.5, $report['workedDays']);
        self::assertSame(0.5, $report['leaveDays']);
        self::assertSame(1.0, $report['sickDays']);
        self::assertSame(8.0, $report['average']);
        self::assertSame('2026-12-01', $report['entries'][0]['date']);
        self::assertSame('09/12/2026 00:30', $report['submittedAt']);
        self::assertArrayHasKey('2026-12-25', $report['holidays']);
    }

    public function testLegacyHoursArePreservedWithoutInventingADuration(): void
    {
        $request = $this->request('2026-11', 1);
        $request->submit([['date' => '2026-11-05', 'hours' => 7.5, 'activity' => 'work']], null);

        $report = $this->builder()->build($request);

        self::assertSame(7.5, $report['total']);
        self::assertSame(1.0, $report['workedDays']);
        self::assertSame(7.5, $report['average']);
        self::assertArrayNotHasKey('days', $report['entries'][0]);
        self::assertSame(7.5, $report['calendar'][1][3]['entry']['hours']);
        self::assertArrayNotHasKey('days', $report['calendar'][1][3]['entry']);
    }

    public function testCalendarAlignsWeekdaysMarksClosedDaysAndKeepsHalfDays(): void
    {
        $request = $this->request('2026-12', 1);
        $request->submit([['date' => '2026-12-01', 'activity' => 'work', 'hours' => 4.0, 'days' => 0.5]], null);

        $calendar = $this->builder()->build($request)['calendar'];

        self::assertNull($calendar[0][0]);
        self::assertSame('2026-12-01', $calendar[0][1]['date']);
        self::assertSame(0.5, $calendar[0][1]['entry']['days']);
        self::assertTrue($calendar[0][5]['weekend']);
        self::assertNotNull($calendar[3][4]['holiday']);
        self::assertSame('2026-12-31', $calendar[4][3]['date']);

        $november = $this->builder()->build($this->request('2026-11', 2))['calendar'];
        self::assertCount(6, $november);
        self::assertNull($november[0][5]);
        self::assertSame('2026-11-01', $november[0][6]['date']);
        self::assertSame('2026-11-30', $november[5][0]['date']);

        $leap = $this->builder()->build($this->request('2028-02', 3))['calendar'];
        self::assertSame('2028-02-29', $leap[4][1]['date']);
    }

    public function testMonthlyRecapUsesLatestSubmissionPerEmployeeAndKeepsAllSheets(): void
    {
        $older = $this->request('2026-11', 1);
        $newer = $this->request('2026-11', 2);
        $december = $this->request('2026-12', 3);
        foreach ([$older, $newer, $december] as $request) {
            $request->submit([['date' => $request->getPeriodStart()->format('Y-m-d'), 'activity' => 'work', 'hours' => $request === $older ? 8.0 : 4.0, 'days' => $request === $older ? 1.0 : 0.5]], null);
            (new \ReflectionProperty(TimesheetRequest::class, 'submittedAt'))->setValue($request, new \DateTimeImmutable($request === $older ? '2026-12-07 10:00:00' : '2026-12-08 10:00:00'));
        }
        $pending = $this->request('2026-11', 4);

        $months = $this->builder()->byMonth([$older, $pending, $december, $newer]);

        self::assertCount(2, $months);
        self::assertSame('2026-12-01', $months[0]['summary']['month']);
        self::assertSame('2026-11-01', $months[1]['summary']['month']);
        self::assertCount(2, $months[1]['sheets']);
        self::assertSame(2, $months[1]['summary']['submissionCount']);
        self::assertCount(1, $months[1]['summary']['rows']);
        self::assertSame(2, $months[1]['summary']['rows'][0]['id']);
        self::assertSame(4.0, $months[1]['summary']['total']);
        self::assertSame(0.5, $months[1]['summary']['workedDays']);
    }

    private function builder(): TimesheetReportBuilder
    {
        return new TimesheetReportBuilder(new LuxembourgPublicHolidayCalendar());
    }

    private function request(string $month, int $id): TimesheetRequest
    {
        $employee = (new TimesheetEmployee())->setFirstName('Alex')->setLastName('Example')->setEmail('alex@example.test');
        $start = new \DateTimeImmutable($month.'-01');
        $request = new TimesheetRequest($employee, str_repeat('a', 64), $start, $start->modify('last day of this month'), new \DateTimeImmutable('2030-01-01'));
        (new \ReflectionProperty(TimesheetRequest::class, 'id'))->setValue($request, $id);

        return $request;
    }
}
