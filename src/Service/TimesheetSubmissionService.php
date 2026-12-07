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

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly LuxembourgPublicHolidayCalendar $holidayCalendar,
        private readonly MailerService $mailerService,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function submit(TimesheetRequest $timesheet, array $hours, array $activities): void
    {
        if ($timesheet->isSubmitted()) {
            return;
        }

        $entries = [];
        $holidays = $this->holidayCalendar->forPeriod($timesheet->getPeriodStart(), $timesheet->getPeriodEnd());

        foreach ($timesheet->getDays() as $day) {
            $key = $day->format('Y-m-d');
            $activity = $activities[$key] ?? 'work';
            if (!is_string($activity) || !isset(self::ACTIVITIES[$activity]) || ($activity === 'holiday' && !isset($holidays[$key]))) {
                throw new \InvalidArgumentException(sprintf('Choose a valid type for day %s.', $day->format('j')));
            }

            $dayHours = 0.0;
            if ($activity === 'work') {
                $rawHours = $hours[$key] ?? '';
                if (!is_scalar($rawHours)) {
                    throw new \InvalidArgumentException(sprintf('Hours for day %s must be between 0 and 24.', $day->format('j')));
                }
                $rawHours = str_replace(',', '.', trim((string) $rawHours));
                if ($rawHours === '') {
                    continue;
                }
                if (!is_numeric($rawHours) || (float) $rawHours < 0 || (float) $rawHours > 24) {
                    throw new \InvalidArgumentException(sprintf('Hours for day %s must be between 0 and 24.', $day->format('j')));
                }
                $dayHours = round((float) $rawHours, 2);
            }

            $entries[] = ['date' => $key, 'hours' => $dayHours, 'activity' => $activity];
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
