<?php
// src/Repository/ManualRevenueRepository.php
namespace App\Repository;

use App\Entity\ManualRevenue;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class ManualRevenueRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ManualRevenue::class);
    }

    /**
     * Récupère les revenus manuels entre deux dates
     */
    public function findBetweenDates(\DateTimeInterface $start, \DateTimeInterface $end): array
    {
        return $this->createQueryBuilder('m')
            ->where('m.createdAt BETWEEN :start AND :end')
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->getQuery()
            ->getResult();
    }

    /**
     * Calcule le total des revenus manuels entre deux dates
     */
    public function sumBetweenDates(\DateTimeInterface $start, \DateTimeInterface $end): float
    {
        return (float) $this->createQueryBuilder('m')
            ->select('SUM(m.amount)')
            ->where('m.createdAt BETWEEN :start AND :end')
            ->setParameter('start', $start)
            ->setParameter('end', $end)
            ->getQuery()
            ->getSingleScalarResult();
    }
    // src/Repository/ManualRevenueRepository.php
public function findByDateRange(\DateTimeInterface $start, \DateTimeInterface $end)
{
    return $this->createQueryBuilder('m')
        ->where('m.createdAt BETWEEN :start AND :end')
        ->setParameter('start', $start)
        ->setParameter('end', $end)
        ->orderBy('m.createdAt', 'DESC')
        ->getQuery()
        ->getResult();
}
}
