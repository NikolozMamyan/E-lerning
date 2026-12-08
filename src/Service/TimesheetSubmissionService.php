<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\TimesheetRequest;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

final class TimesheetSubmissionService
{
    public const ACTIVITIES = [
        'work' => 'Work',
        'leave' => 'Leave',
        'sick' => 'Sick leave',
        'holiday' => 'Public holiday',
    ];

    public const DURATIONS = ['half' => 0.5, 'full' => 1.0];
    private const HOURS_PER_DAY = 8;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly LuxembourgPublicHolidayCalendar $holidayCalendar,
        private readonly MailerService $mailerService,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function submit(TimesheetRequest $timesheet, array $durations, array $activities): void
    {
        if ($timesheet->isSubmitted()) {
            return;
        }

        $entries = [];
        $holidays = $this->holidayCalendar->forPeriod($timesheet->getPeriodStart(), $timesheet->getPeriodEnd());

        foreach ($timesheet->getDays() as $day) {
            $key = $day->format('Y-m-d');
            $activity = $activities[$key] ?? 'work';
            $duration = $durations[$key] ?? '';
            if ($duration === '' && ($activity === '' || $activity === 'work')) {
                continue;
            }
            if (!is_string($activity) || !isset(self::ACTIVITIES[$activity]) || ($activity === 'holiday' && !isset($holidays[$key]))) {
                throw new \InvalidArgumentException(sprintf('Choose a valid type for day %s.', $day->format('j')));
            }
            if ($day->format('N') >= 6 && !isset($holidays[$key])) {
                throw new \InvalidArgumentException(sprintf('Day %s is a weekend and is closed.', $day->format('j')));
            }
            if (isset($holidays[$key]) && ($activity !== 'holiday' || $duration !== 'full')) {
                throw new \InvalidArgumentException(sprintf('Day %s is a public holiday and is closed.', $day->format('j')));
            }
            if (!is_string($duration) || !isset(self::DURATIONS[$duration])) {
                throw new \InvalidArgumentException(sprintf('Choose a half day or full day for day %s.', $day->format('j')));
            }

            $days = self::DURATIONS[$duration];
            $entries[] = [
                'date' => $key,
                'hours' => $activity === 'work' ? $days * self::HOURS_PER_DAY : 0.0,
                'activity' => $activity,
                'days' => $days,
            ];
        }

        if ($entries === []) {
            throw new \InvalidArgumentException('Please fill in at least one day before submitting.');
        }

        $timesheet->submit($entries, null);
        $this->em->flush();

        $employee = $timesheet->getEmployee();
        try {
            $this->mailerService->send(
                'pruffin@les-consultants.lu',
                sprintf('Timesheet submitted - %s - %s', $employee->getFullName(), $timesheet->getPeriodStart()->format('F Y')),
                'emails/timesheet_submitted.html.twig',
                ['employee' => $employee, 'timesheet' => $timesheet],
            );
        } catch (\Throwable $exception) {
            $this->logger->error('Unable to send the timesheet submission notification.', [
                'timesheetId' => $timesheet->getId(),
                'employeeId' => $employee->getId(),
                'exception' => $exception,
            ]);
        }
    }
}
