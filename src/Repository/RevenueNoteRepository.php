<?php
// src/Repository/RevenueNoteRepository.php
namespace App\Repository;

use App\Entity\RevenueNote;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class RevenueNoteRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, RevenueNote::class);
    }

}
