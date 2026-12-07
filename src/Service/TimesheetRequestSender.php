<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\TimesheetEmployee;
use App\Entity\TimesheetRequest;
use App\Repository\TimesheetRequestRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

final class TimesheetRequestSender
{
    public const LINK_VALIDITY_DAYS = 14;

    public function __construct(
        private readonly TimesheetRequestRepository $requestRepository,
        private readonly EntityManagerInterface $em,
        private readonly MailerService $mailerService,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param iterable<TimesheetEmployee> $employees
     *
     * @return array{sent: int, failed: int}
     */
    public function send(
        iterable $employees,
        \DateTimeImmutable $month,
        ?string $message,
    ): array {
        $periodStart = $month->modify('first day of this month')->setTime(0, 0);
        $periodEnd = $periodStart->modify('last day of this month');
        $subject = 'Timesheet - '.$periodStart->format('F');
        $result = ['sent' => 0, 'failed' => 0];
        $expiresAt = new \DateTimeImmutable(sprintf('+%d days', self::LINK_VALIDITY_DAYS));

        foreach ($employees as $employee) {
            $token = bin2hex(random_bytes(32));
            $request = new TimesheetRequest(
                $employee,
                hash('sha256', $token),
                $periodStart,
                $periodEnd,
                $expiresAt,
                $message
            );

            try {
                $this->requestRepository->removePendingForPeriod($employee, $periodStart, $periodEnd);
                $this->em->persist($request);
                $this->em->flush();
            } catch (\Throwable $exception) {
                ++$result['failed'];
                $this->logger->error('Unable to create a timesheet request.', [
                    'employeeId' => $employee->getId(),
                    'exception' => $exception,
                ]);
                continue;
            }

            try {
                $this->mailerService->send(
                    $employee->getEmail(),
                    $subject,
                    'emails/timesheet_request.html.twig',
                    [
                        'employee' => $employee,
                        'request' => $request,
                        'token' => $token,
                        'message' => $message,
                        'subject' => $subject,
                    ]
                );
                ++$result['sent'];
            } catch (\Throwable $exception) {
                ++$result['failed'];
                $this->em->remove($request);
                $this->em->flush();
                $this->logger->error('Unable to send a timesheet request.', [
                    'employeeId' => $employee->getId(),
                    'exception' => $exception,
                ]);
            }
        }

        return $result;
    }
}
