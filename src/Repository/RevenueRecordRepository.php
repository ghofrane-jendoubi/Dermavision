<?php

namespace App\Repository;

use App\Entity\RevenueRecord;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<RevenueRecord>
 */
class RevenueRecordRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RevenueRecord::class);
    }

    /**
     * Add a new RevenueRecord to the database.
     */
    public function add(RevenueRecord $entity, bool $flush = false): void
    {
        $this->getEntityManager()->persist($entity);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * Remove a RevenueRecord from the database.
     */
    public function remove(RevenueRecord $entity, bool $flush = false): void
    {
        $this->getEntityManager()->remove($entity);
        if ($flush) {
            $this->getEntityManager()->flush();
        }
    }

    /**
     * Find total revenue by type.
     */
    public function getTotalRevenueByType(string $type): float
    {
        $qb = $this->createQueryBuilder('r')
            ->select('SUM(r.amount)')
            ->where('r.revenueType = :type')
            ->setParameter('type', $type);

        return (float) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * Get total revenue (all types).
     */
    public function getTotalRevenue(): float
    {
        $qb = $this->createQueryBuilder('r')
            ->select('SUM(r.amount)');

        return (float) $qb->getQuery()->getSingleScalarResult();
    }

    /**
     * Find records between two dates.
     */
    public function findBetweenDates(\DateTimeInterface $start, \DateTimeInterface $end): array
    {
        return $this->createQueryBuilder('r')
            ->where('r.date BETWEEN :start AND :end')
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->orderBy('r.date', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
