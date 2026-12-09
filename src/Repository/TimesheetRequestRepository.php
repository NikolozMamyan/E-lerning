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
    public function findLatest(?int $limit = 300, ?\DateTimeImmutable $month = null): array
    {
        $query = $this->createQueryBuilder('r')
            ->addSelect('e')
            ->join('r.employee', 'e')
            ->orderBy('r.periodStart', 'DESC')
            ->addOrderBy('r.sentAt', 'DESC')
            ->addOrderBy('r.id', 'DESC');
        if ($month !== null) {
            $start = $month->modify('first day of this month')->setTime(0, 0);
            $query->andWhere('r.periodStart >= :monthStart AND r.periodStart < :monthEnd')
                ->setParameter('monthStart', $start, 'date_immutable')
                ->setParameter('monthEnd', $start->modify('+1 month'), 'date_immutable');
        }
        if ($limit !== null) {
            $query->setMaxResults($limit);
        }

        return $query->getQuery()->getResult();
    }

    /** @return list<\DateTimeImmutable> */
    public function findAvailableMonths(): array
    {
        $rows = $this->createQueryBuilder('r')
            ->select('DISTINCT r.periodStart AS start')
            ->orderBy('r.periodStart', 'DESC')
            ->getQuery()->getResult();
        $months = [];
        foreach ($rows as $row) {
            $month = $row['start']->modify('first day of this month');
            $months[$month->format('Y-m')] = $month;
        }

        return array_values($months);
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
