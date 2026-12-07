<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\TimesheetEmployee;
use App\Entity\TimesheetRequest;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<TimesheetRequest> */
final class TimesheetRequestRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TimesheetRequest::class);
    }

    public function findOneByToken(string $token): ?TimesheetRequest
    {
        return $this->findOneBy(['tokenHash' => hash('sha256', $token)]);
    }

    /** @return TimesheetRequest[] */
    public function findLatest(int $limit = 300): array
    {
        return $this->createQueryBuilder('r')
            ->addSelect('e')
            ->join('r.employee', 'e')
            ->orderBy('r.sentAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Invalidates unsubmitted links already sent to an employee for the same period.
     */
    public function removePendingForPeriod(
        TimesheetEmployee $employee,
        \DateTimeImmutable $start,
        \DateTimeImmutable $end,
    ): void {
        $this->createQueryBuilder('r')
            ->delete()
            ->where('r.employee = :employee')
            ->andWhere('r.periodStart = :start')
            ->andWhere('r.periodEnd = :end')
            ->andWhere('r.submittedAt IS NULL')
            ->setParameter('employee', $employee)
            ->setParameter('start', $start, 'date_immutable')
            ->setParameter('end', $end, 'date_immutable')
            ->getQuery()
            ->execute();
    }
}
