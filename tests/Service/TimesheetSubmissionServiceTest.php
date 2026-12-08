<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Entity\TimesheetEmployee;
use App\Entity\TimesheetRequest;
use App\Service\LuxembourgPublicHolidayCalendar;
use App\Service\MailerService;
use App\Service\TimesheetSubmissionService;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Exception\TransportException;

final class TimesheetSubmissionServiceTest extends TestCase
{
    public function testRecordsWorkLeaveAndSicknessWithoutCommentsOrAbsenceHours(): void
    {
        $timesheet = $this->timesheet();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('flush');

        $this->submissionService($em)->submit($timesheet, [
            '2026-12-01' => 'half',
            '2026-12-02' => 'half',
            '2026-12-03' => 'full',
            '2027-01-01' => 'full',
        ], [
            '2026-12-01' => 'work',
            '2026-12-02' => 'leave',
            '2026-12-03' => 'sick',
        ]);

        self::assertTrue($timesheet->isSubmitted());
        self::assertSame([
            ['date' => '2026-12-01', 'hours' => 4.0, 'activity' => 'work', 'days' => 0.5],
            ['date' => '2026-12-02', 'hours' => 0.0, 'activity' => 'leave', 'days' => 0.5],
            ['date' => '2026-12-03', 'hours' => 0.0, 'activity' => 'sick', 'days' => 1.0],
        ], $timesheet->getEntries());
        self::assertSame(4.0, $timesheet->getTotalHours());
        self::assertNull($timesheet->getComment());
    }

    public function testAMonthOfLeaveCanBeSubmittedWithoutWorkingHours(): void
    {
        $timesheet = $this->timesheet();
        $activities = [];
        $durations = [];
        $holidays = (new LuxembourgPublicHolidayCalendar())->forPeriod($timesheet->getPeriodStart(), $timesheet->getPeriodEnd());
        foreach ($timesheet->getDays() as $day) {
            if ($day->format('N') >= 6 && !isset($holidays[$day->format('Y-m-d')])) {
                continue;
            }
            $activities[$day->format('Y-m-d')] = isset($holidays[$day->format('Y-m-d')]) ? 'holiday' : 'leave';
            $durations[$day->format('Y-m-d')] = 'full';
        }
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('flush');

        $this->submissionService($em)->submit($timesheet, $durations, $activities);

        self::assertCount(24, $timesheet->getEntries());
        self::assertSame(['leave' => 22, 'holiday' => 2], array_count_values(array_column($timesheet->getEntries(), 'activity')));
        self::assertEquals(0, $timesheet->getTotalHours());
        self::assertTrue($timesheet->isSubmitted());
    }

    /** @dataProvider invalidEntries */
    public function testInvalidEntriesDoNotSubmitOrFlush(array $durations, array $activities): void
    {
        $timesheet = $this->timesheet();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('flush');
        $mailer = $this->createMock(MailerService::class);
        $mailer->expects(self::never())->method('send');

        try {
            $this->submissionService($em, $mailer)->submit($timesheet, $durations, $activities);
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
            'negative duration' => [['2026-12-01' => '-1'], []],
            'arbitrary hours' => [['2026-12-01' => '8'], []],
            'quarter day' => [['2026-12-01' => 'quarter'], []],
            'numeric fraction' => [['2026-12-01' => '0.5'], []],
            'malformed duration' => [['2026-12-01' => ['half']], []],
            'missing leave duration' => [[], ['2026-12-01' => 'leave']],
            'outside the month' => [['2027-01-01' => 'full'], []],
            'invalid day after a valid day' => [['2026-12-01' => 'full', '2026-12-02' => 'quarter'], []],
            'leave on a closed public holiday' => [['2026-12-25' => 'full'], ['2026-12-25' => 'leave']],
            'sickness on a closed public holiday' => [['2026-12-25' => 'full'], ['2026-12-25' => 'sick']],
            'half of a closed public holiday' => [['2026-12-25' => 'half'], ['2026-12-25' => 'holiday']],
            'default work on a Saturday' => [['2026-12-05' => 'full'], []],
            'half-day work on a Sunday' => [['2026-12-06' => 'half'], ['2026-12-06' => 'work']],
            'leave on a Saturday' => [['2026-12-12' => 'full'], ['2026-12-12' => 'leave']],
            'sickness on a Sunday' => [['2026-12-13' => 'half'], ['2026-12-13' => 'sick']],
        ];
    }

    public function testPublicHolidaysAreSavedWithoutWorkingHours(): void
    {
        $timesheet = $this->timesheet();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('flush');

        $this->submissionService($em)->submit(
            $timesheet,
            ['2026-12-25' => 'full', '2026-12-26' => 'full'],
            ['2026-12-25' => 'holiday', '2026-12-26' => 'holiday'],
        );

        self::assertSame([
            ['date' => '2026-12-25', 'hours' => 0.0, 'activity' => 'holiday', 'days' => 1.0],
            ['date' => '2026-12-26', 'hours' => 0.0, 'activity' => 'holiday', 'days' => 1.0],
        ], $timesheet->getEntries());
        self::assertEquals(0, $timesheet->getTotalHours());
    }

    public function testWorkCannotBeRecordedOnAClosedPublicHoliday(): void
    {
        $timesheet = $this->timesheet();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('flush');
        $mailer = $this->createMock(MailerService::class);
        $mailer->expects(self::never())->method('send');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Day 25 is a public holiday and is closed.');

        $this->submissionService($em, $mailer)->submit(
            $timesheet,
            ['2026-12-25' => 'half'],
            ['2026-12-25' => 'work'],
        );
    }

    public function testNotificationIsSentToTheAdministratorAfterSaving(): void
    {
        $timesheet = $this->timesheet();
        $saved = false;
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('flush')->willReturnCallback(static function () use (&$saved): void {
            $saved = true;
        });
        $mailer = $this->createMock(MailerService::class);
        $mailer->expects(self::once())->method('send')
            ->with(
                'pruffin@les-consultants.lu',
                'Timesheet submitted - Alex Example - December 2026',
                'emails/timesheet_submitted.html.twig',
                ['employee' => $timesheet->getEmployee(), 'timesheet' => $timesheet],
            )
            ->willReturnCallback(static function () use (&$saved, $timesheet): void {
                self::assertTrue($saved);
                self::assertNotNull($timesheet->getSubmittedAt());
            });

        $this->submissionService($em, $mailer)->submit($timesheet, ['2026-12-01' => 'full'], []);
    }

    public function testMailFailureKeepsTheSubmittedTimesheet(): void
    {
        $timesheet = $this->timesheet();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('flush');
        $exception = new TransportException('SMTP unavailable');
        $mailer = $this->createMock(MailerService::class);
        $mailer->expects(self::once())->method('send')->willThrowException($exception);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('error')
            ->with('Unable to send the timesheet submission notification.', self::callback(
                static fn (array $context): bool => $context['exception'] === $exception,
            ));

        $this->submissionService($em, $mailer, $logger)->submit($timesheet, ['2026-12-01' => 'full'], []);

        self::assertTrue($timesheet->isSubmitted());
        self::assertSame(8.0, $timesheet->getTotalHours());
    }

    public function testFailedSaveDoesNotSendANotification(): void
    {
        $em = $this->createMock(EntityManagerInterface::class);
        $exception = new \RuntimeException('Database unavailable');
        $em->expects(self::once())->method('flush')->willThrowException($exception);
        $mailer = $this->createMock(MailerService::class);
        $mailer->expects(self::never())->method('send');

        $this->expectExceptionObject($exception);

        $this->submissionService($em, $mailer)->submit($this->timesheet(), ['2026-12-01' => 'full'], []);
    }

    public function testRepeatedSubmissionDoesNotSendAnotherNotification(): void
    {
        $timesheet = $this->timesheet();
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::once())->method('flush');
        $mailer = $this->createMock(MailerService::class);
        $mailer->expects(self::once())->method('send');
        $service = $this->submissionService($em, $mailer);

        $service->submit($timesheet, ['2026-12-01' => 'full'], []);
        $submittedAt = $timesheet->getSubmittedAt();
        $service->submit($timesheet, ['2026-12-02' => 'half'], []);

        self::assertSame($submittedAt, $timesheet->getSubmittedAt());
        self::assertSame([
            ['date' => '2026-12-01', 'hours' => 8.0, 'activity' => 'work', 'days' => 1.0],
        ], $timesheet->getEntries());
    }

    private function submissionService(EntityManagerInterface $em, ?MailerService $mailer = null, ?LoggerInterface $logger = null): TimesheetSubmissionService
    {
        return new TimesheetSubmissionService(
            $em,
            new LuxembourgPublicHolidayCalendar(),
            $mailer ?? $this->createMock(MailerService::class),
            $logger ?? $this->createMock(LoggerInterface::class),
        );
    }

    private function timesheet(): TimesheetRequest
    {
        return new TimesheetRequest(
            (new TimesheetEmployee())->setFirstName('Alex')->setLastName('Example')->setEmail('alex@example.test'),
            str_repeat('a', 64),
            new \DateTimeImmutable('2026-12-01'),
            new \DateTimeImmutable('2026-12-31'),
            new \DateTimeImmutable('+14 days'),
        );
    }
}
