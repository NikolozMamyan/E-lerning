<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\TimesheetEmployee;
use App\Entity\TimesheetRequest;
use App\Service\LuxembourgPublicHolidayCalendar;
use App\Service\TimesheetSubmissionService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;

final class TimesheetSubmissionServiceTest extends TestCase
{
    public function testRecordsWorkLeaveAndSicknessWithoutCommentsOrAbsenceHours(): void
    {
        $timesheet = $this->timesheet();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('flush');

        (new TimesheetSubmissionService($em, new LuxembourgPublicHolidayCalendar()))->submit($timesheet, [
            '2026-12-01' => '7,5',
            '2026-12-02' => '8',
            '2027-01-01' => '12',
        ], [
            '2026-12-01' => 'work',
            '2026-12-02' => 'leave',
            '2026-12-03' => 'sick',
        ]);

        self::assertTrue($timesheet->isSubmitted());
        self::assertSame([
            ['date' => '2026-12-01', 'hours' => 7.5, 'activity' => 'work'],
            ['date' => '2026-12-02', 'hours' => 0.0, 'activity' => 'leave'],
            ['date' => '2026-12-03', 'hours' => 0.0, 'activity' => 'sick'],
        ], $timesheet->getEntries());
        self::assertSame(7.5, $timesheet->getTotalHours());
        self::assertNull($timesheet->getComment());
    }

    public function testAMonthOfLeaveCanBeSubmittedWithoutWorkingHours(): void
    {
        $timesheet = $this->timesheet();
        $activities = [];
        foreach ($timesheet->getDays() as $day) {
            $activities[$day->format('Y-m-d')] = 'leave';
        }
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('flush');

        (new TimesheetSubmissionService($em, new LuxembourgPublicHolidayCalendar()))->submit($timesheet, [], $activities);

        self::assertCount(31, $timesheet->getEntries());
        self::assertEquals(0, $timesheet->getTotalHours());
        self::assertTrue($timesheet->isSubmitted());
    }

    /** @dataProvider invalidEntries */
    public function testInvalidEntriesDoNotSubmitOrFlush(array $hours, array $activities): void
    {
        $timesheet = $this->timesheet();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('flush');

        try {
            (new TimesheetSubmissionService($em, new LuxembourgPublicHolidayCalendar()))->submit($timesheet, $hours, $activities);
            self::fail('Invalid entries must be rejected.');
        } catch (\InvalidArgumentException $exception) {
            self::assertNotSame('', $exception->getMessage());
            self::assertFalse($timesheet->isSubmitted());
            self::assertSame([], $timesheet->getEntries());
        }
    }

    public static function invalidEntries(): array
    {
        return [
            'empty month' => [[], []],
            'unknown type' => [[], ['2026-12-01' => 'other']],
            'public holiday on an ordinary day' => [[], ['2026-12-01' => 'holiday']],
            'malformed type' => [[], ['2026-12-01' => ['work']]],
            'negative hours' => [['2026-12-01' => '-1'], []],
            'more than 24 hours' => [['2026-12-01' => '24.01'], []],
            'not a number' => [['2026-12-01' => 'invalid'], []],
            'malformed hours' => [['2026-12-01' => ['8']], []],
            'infinite hours' => [['2026-12-01' => '1e500'], []],
            'outside the month' => [['2027-01-01' => '8'], []],
            'invalid day after a valid day' => [['2026-12-01' => '8', '2026-12-02' => '25'], []],
        ];
    }

    public function testPublicHolidaysAreSavedWithoutWorkingHours(): void
    {
        $timesheet = $this->timesheet();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('flush');

        (new TimesheetSubmissionService($em, new LuxembourgPublicHolidayCalendar()))->submit(
            $timesheet,
            ['2026-12-25' => '8'],
            ['2026-12-25' => 'holiday', '2026-12-26' => 'holiday'],
        );

        self::assertSame([
            ['date' => '2026-12-25', 'hours' => 0.0, 'activity' => 'holiday'],
            ['date' => '2026-12-26', 'hours' => 0.0, 'activity' => 'holiday'],
        ], $timesheet->getEntries());
        self::assertEquals(0, $timesheet->getTotalHours());
    }

    public function testHoursCanBeRecordedWhenAPublicHolidayWasWorked(): void
    {
        $timesheet = $this->timesheet();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('flush');

        (new TimesheetSubmissionService($em, new LuxembourgPublicHolidayCalendar()))->submit(
            $timesheet,
            ['2026-12-25' => '4'],
            ['2026-12-25' => 'work'],
        );

        self::assertSame([
            ['date' => '2026-12-25', 'hours' => 4.0, 'activity' => 'work'],
        ], $timesheet->getEntries());
        self::assertSame(4.0, $timesheet->getTotalHours());
    }

    private function timesheet(): TimesheetRequest
    {
        return new TimesheetRequest(
            new TimesheetEmployee(),
            str_repeat('a', 64),
            new \DateTimeImmutable('2026-12-01'),
            new \DateTimeImmutable('2026-12-31'),
            new \DateTimeImmutable('+14 days'),
        );
    }
}
