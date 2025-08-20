<?php
namespace App\Repository;

use App\Entity\Consultation;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use App\Entity\User; 

class ConsultationRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Consultation::class);
    }

    public function findAllPatients()
    {
        return $this->createQueryBuilder('c')
            ->select('DISTINCT p.id, p.firstname, p.lastname')
            ->join('c.patient', 'p')
            ->orderBy('p.firstname', 'ASC')
            ->getQuery()
            ->getResult();
    }

    public function countTodayConsultations(User $doctor): int
{
    return $this->createQueryBuilder('c')
        ->select('COUNT(c.id)')
        ->join('c.messages', 'm')
        ->where('m.sender = :doctor')
        ->andWhere('DATE(c.createdAt) = :today')
        ->setParameter('doctor', $doctor)
        ->setParameter('today', (new \DateTime())->format('Y-m-d'))
        ->getQuery()
        ->getSingleScalarResult();
}

public function countUnreadMessages(User $doctor): int
{
    return $this->createQueryBuilder('c')
        ->select('COUNT(m.id)')
        ->join('c.messages', 'm')
        ->where('m.receiver = :doctor')
        ->andWhere('m.isRead = false')
        ->setParameter('doctor', $doctor)
        ->getQuery()
        ->getSingleScalarResult();
}
}