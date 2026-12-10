<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\TimesheetEmployee;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<TimesheetEmployee> */
final class TimesheetEmployeeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, TimesheetEmployee::class);
    }

    /** @return TimesheetEmployee[] */
    public function findAllOrdered(): array
    {
        return $this->findBy([], ['firstName' => 'ASC', 'lastName' => 'ASC']);
    }
}
