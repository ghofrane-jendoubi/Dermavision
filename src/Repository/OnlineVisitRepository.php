<?php
// src/Repository/OnlineVisitRepository.php

namespace App\Repository;

use App\Entity\OnlineVisit;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use App\Entity\User;
use Symfony\Component\Security\Core\User\UserInterface;
/**
 * @extends ServiceEntityRepository<OnlineVisit>
 *
 * @method OnlineVisit|null find($id, $lockMode = null, $lockVersion = null)
 * @method OnlineVisit|null findOneBy(array $criteria, array $orderBy = null)
 * @method OnlineVisit[]    findAll()
 * @method OnlineVisit[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class OnlineVisitRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OnlineVisit::class);
    }

    // Exemple d'une méthode personnalisée
    public function findUpcomingVisitsForDoctor(int $doctorId): array
    {
        return $this->createQueryBuilder('v')
            ->andWhere('v.doctor = :doctorId')
            ->andWhere('v.scheduledAt >= :now')
            ->setParameter('doctorId', $doctorId)
            ->setParameter('now', new \DateTime())
            ->orderBy('v.scheduledAt', 'ASC')
            ->getQuery()
            ->getResult();
    }
   
public function findNextAppointment(User $doctor): ?OnlineVisit
{
    return $this->createQueryBuilder('o')
        ->where('o.doctor = :doctor')
        ->andWhere('o.scheduledAt > :now')
        ->setParameter('doctor', $doctor)
        ->setParameter('now', new \DateTime())
        ->orderBy('o.scheduledAt', 'ASC')
        ->setMaxResults(1)
        ->getQuery()
        ->getOneOrNullResult();
}

public function getWeeklyStats(User $doctor): array
{
    $stats = [];
    for ($i = 6; $i >= 0; $i--) {
        $startDate = new \DateTime("-$i days 00:00:00");
        $endDate = new \DateTime("-$i days 23:59:59");
        
        $count = $this->createQueryBuilder('o')
            ->select('COUNT(o.id)')
            ->where('o.doctor = :doctor')
            ->andWhere('o.scheduledAt BETWEEN :start AND :end')
            ->setParameter('doctor', $doctor)
            ->setParameter('start', $startDate)
            ->setParameter('end', $endDate)
            ->getQuery()
            ->getSingleScalarResult();
        
        $stats['labels'][] = $startDate->format('D');
        $stats['data'][] = $count;
    }

    return $stats;
}}