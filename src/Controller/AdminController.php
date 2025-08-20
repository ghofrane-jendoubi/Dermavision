<?php

// src/Controller/AdminController.php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\HttpFoundation\Request;
use App\Repository\CommandeRepository;
use App\Repository\UserRepository;
use App\Repository\ProduitRepository;
use Doctrine\ORM\EntityManagerInterface;
use App\Entity\OnlineVisit;
use App\Entity\RevenueNote;
use App\Entity\ManualRevenue;
Use App\Entity\Commande;
use Psr\Log\LoggerInterface;
final class AdminController extends AbstractController
{
   #[Route('/admin/dashboard', name: 'admin_dashboard')]
public function dashboard(
    UserRepository $userRepository,
    EntityManagerInterface $em,
    ProduitRepository $produitRepository
): Response {
    // Statistiques patients
    $totalPatients = $userRepository->countPatients();
    $newPatientsThisMonth = $userRepository->countNewPatientsThisMonth();
    $monthlyPatientCounts = $userRepository->getMonthlyPatientCounts();
    $last6Months = $userRepository->getLast6Months();

    // Calcul croissance patients
    $patientGrowth = 0;
    if (count($monthlyPatientCounts) > 1) {
        $firstMonth = $monthlyPatientCounts[0] ?: 1;
        $lastMonth = $monthlyPatientCounts[count($monthlyPatientCounts)-1];
        $patientGrowth = round(($lastMonth - $firstMonth) / $firstMonth * 100, 2);
    }

    // Consultations
    $totalConsultations = $em->getRepository(OnlineVisit::class)->count(['isPaid' => true]);
    $pendingConsultations = $em->getRepository(OnlineVisit::class)->count(['isPaid' => false]);
    $totalMarketplaceOrders = $em->getRepository(Commande::class)->count();
    $newMarketplaceOrders = $em->getRepository(Commande::class)->countThisMonthOrders();

    // Nombre total de produits
    $totalProducts = $produitRepository->count([]);

    // Revenus totaux (30 derniers jours)
    $startDate = (new \DateTime())->modify('-30 days');
    $endDate = new \DateTime();
    
    // Calcul du revenu total
    $revenueData = $this->getRevenueData($em, $startDate, $endDate);
    $totalRevenue = $revenueData['onlineVisits']['total'] 
                  + $revenueData['marketplace']['total'] 
                  + $revenueData['delivery']['total'];

    // Données quotidiennes pour le graphique
    $dailyRevenueData = $em->getConnection()->executeQuery(
        "SELECT 
            DATE(v.scheduled_at) as day_date,
            COUNT(v.id) * 50 as visit_revenue,
            (SELECT IFNULL(SUM(c.total), 0) FROM commande c WHERE DATE(c.date) = DATE(v.scheduled_at) AND c.is_paid = 1) as marketplace_revenue,
            (SELECT IFNULL(SUM(m.amount), 0) FROM manual_revenue m WHERE DATE(m.created_at) = DATE(v.scheduled_at)) as delivery_revenue
         FROM online_visit v
         WHERE v.is_paid = 1
         AND v.scheduled_at BETWEEN :start AND :end
         GROUP BY day_date
         ORDER BY day_date ASC",
        [
            'start' => $startDate->format('Y-m-d H:i:s'),
            'end' => $endDate->format('Y-m-d H:i:s')
        ]
    )->fetchAllAssociative();

    // Préparation données graphique
    $dailyLabels = [];
    $dailyVisitRevenue = [];
    $dailyMarketplaceRevenue = [];
    $dailyDeliveryRevenue = [];
    
    foreach ($dailyRevenueData as $dayData) {
        $dailyLabels[] = (new \DateTime($dayData['day_date']))->format('d M');
        $dailyVisitRevenue[] = $dayData['visit_revenue'];
        $dailyMarketplaceRevenue[] = $dayData['marketplace_revenue'];
        $dailyDeliveryRevenue[] = $dayData['delivery_revenue'];
    }

    // Calcul croissance globale
    $revenueGrowth = 0;
    if (count($dailyVisitRevenue) > 1) {
        $firstDay = ($dailyVisitRevenue[0] + $dailyMarketplaceRevenue[0] + $dailyDeliveryRevenue[0]) ?: 1;
        $lastDay = end($dailyVisitRevenue) + end($dailyMarketplaceRevenue) + end($dailyDeliveryRevenue);
        $revenueGrowth = round(($lastDay - $firstDay) / $firstDay * 100, 2);
    }

    // Activités récentes (sans les produits)
    $recentOrders = $em->getRepository(Commande::class)->findBy(['isPaid' => true], ['date' => 'DESC'], 5);
    $recentVisits = $em->getRepository(OnlineVisit::class)->findBy(['isPaid' => true], ['scheduledAt' => 'DESC'], 5);

    $recentActivities = [];
    
    foreach ($recentOrders as $order) {
            $recentActivities[] = [
                'color' => '#5cb85c',
                'icon' => 'cart-check',
                'description' => 'New order #' . $order->getId() . ' (' . $order->getTotal() . ' DT)',
                'time' => $order->getDate()
            ];
        }
        
        foreach ($recentVisits as $visit) {
            $patient = $visit->getPatient();
            $patientName = $patient->getFirstname() . ' ' . $patient->getLastname();
            
            $recentActivities[] = [
                'color' => '#f0ad4e',
                'icon' => 'calendar-check',
                'description' => 'New consultation with ' . $patientName,
                'time' => $visit->getScheduledAt()
            ];
        }
    
    // Trier par date décroissante
    usort($recentActivities, function($a, $b) {
        return $b['time'] <=> $a['time'];
    });
    
    // Garder seulement les 5 plus récentes
    $recentActivities = array_slice($recentActivities, 0, 5);

    return $this->render('admin/dashboard.html.twig', [
        'totalPatients' => $totalPatients,
        'newPatientsThisMonth' => $newPatientsThisMonth,
        'totalConsultations' => $totalConsultations,
        'totalMarketplaceOrders' => $totalMarketplaceOrders,
        'newMarketplaceOrders' => $newMarketplaceOrders,
        'pendingConsultations' => $pendingConsultations,
        'totalRevenue' => $totalRevenue,
        'revenueGrowth' => $revenueGrowth,
        'totalProducts' => $totalProducts,
        'dailyLabels' => $dailyLabels,
        'dailyVisitRevenue' => $dailyVisitRevenue,
        'dailyMarketplaceRevenue' => $dailyMarketplaceRevenue,
        'dailyDeliveryRevenue' => $dailyDeliveryRevenue,
        'recentActivities' => $recentActivities
    ]);
}

    #[Route('/admin/orders', name: 'admin_orders')]
public function allOrders(Request $request, CommandeRepository $commandeRepository): Response
{
    $date = $request->query->get('date');
    $minTotal = $request->query->get('min_total');

    $qb = $commandeRepository->createQueryBuilder('c');

    if ($date) {
        $startDate = new \DateTimeImmutable($date . ' 00:00:00');
        $endDate = new \DateTimeImmutable($date . ' 23:59:59');

        $qb->andWhere('c.date BETWEEN :start AND :end')
           ->setParameter('start', $startDate)
           ->setParameter('end', $endDate);
    }

    if ($minTotal) {
        $qb->andWhere('c.total >= :minTotal')
           ->setParameter('minTotal', $minTotal);
    }

    $commandes = $qb->getQuery()->getResult();

    return $this->render('Admin/admincommandes.html.twig', [
        'commandes' => $commandes
    ]);
}
 private LoggerInterface $logger;

    public function __construct(LoggerInterface $logger) 
    {
        $this->logger = $logger;
    }

#[Route('/admin/revenue', name: 'admin_revenue')]
    public function dashboardRevenue(
        EntityManagerInterface $em,
        Request $request
    ): Response {
        // Date handling
        $startDate = $request->query->get('start') 
            ? new \DateTime($request->query->get('start'))
            : (new \DateTime())->modify('-30 days');
        
        $endDate = $request->query->get('end')
            ? new \DateTime($request->query->get('end'))
            : new \DateTime();

        // Handle form submissions
        if ($request->isMethod('POST')) {
            // Add manual delivery payment
            if ($request->request->has('add_manual_payment')) {
                $amount = $request->request->get('amount');
                $description = $request->request->get('description');
                
                $manualPayment = new ManualRevenue();
                $manualPayment->setAmount($amount)
                    ->setDescription($description)
                    ->setAddedBy($this->getUser())
                    ->setCreatedAt(new \DateTime());
                
                $em->persist($manualPayment);
                $em->flush();
                
                $this->addFlash('success', 'Manual payment added successfully');
            }
            
            // Add admin note
            if ($request->request->has('add_note')) {
                $noteContent = $request->request->get('note_content');
                
                $note = new RevenueNote();
                $note->setContent($noteContent)
                    ->setAdmin($this->getUser())
                    ->setCreatedAt(new \DateTime());
                
                $em->persist($note);
                $em->flush();
                
                $this->addFlash('success', 'Note saved successfully');
            }
        }

        // Get all data
        $revenueData = $this->getRevenueData($em, $startDate, $endDate);
        $manualPayments = $em->getRepository(ManualRevenue::class)
            ->findByDateRange($startDate, $endDate);
        $notes = $em->getRepository(RevenueNote::class)
            ->findBy(['admin' => $this->getUser()], ['createdAt' => 'DESC']);

        return $this->render('Admin/revenue_dashboard.html.twig', [
            'revenueData' => $revenueData,
            'manualPayments' => $manualPayments,
            'notes' => $notes,
            'filter' => [
                'start' => $startDate->format('Y-m-d'),
                'end' => $endDate->format('Y-m-d')
            ],
            'period' => [
                'start' => $startDate,
                'end' => $endDate
            ]
        ]);
    }

   private function getRevenueData(
    EntityManagerInterface $em,
    \DateTimeInterface $startDate,
    \DateTimeInterface $endDate
): array {
    // Version finale déboguée
    $onlineVisitsCount = (int)$em->getRepository(OnlineVisit::class)
        ->createQueryBuilder('v')
        ->select('COUNT(v.id)')
        ->where('v.isPaid = true')

        ->getQuery()
        ->getSingleScalarResult();

    $onlineVisitsTotal = $onlineVisitsCount * 50; // 50 DT par consultation

    // Marketplace Orders
    $marketplace = $em->createQueryBuilder()
        ->select('COUNT(c.id) as count', 'SUM(c.total) as total')
        ->from(Commande::class, 'c')
        ->where('c.isPaid = true')
        ->andWhere('c.date BETWEEN :start AND :end')
        ->setParameter('start', $startDate->format('Y-m-d 00:00:00'))
        ->setParameter('end', $endDate->format('Y-m-d 23:59:59'))
        ->getQuery()
        ->getSingleResult();

    // Manual Payments
    $delivery = $em->createQueryBuilder()
        ->select('COUNT(m.id) as count', 'SUM(m.amount) as total')
        ->from(ManualRevenue::class, 'm')
        ->where('m.createdAt BETWEEN :start AND :end')
        ->setParameter('start', $startDate->format('Y-m-d 00:00:00'))
        ->setParameter('end', $endDate->format('Y-m-d 23:59:59'))
        ->getQuery()
        ->getSingleResult();

    return [
        'onlineVisits' => [
            'count' => $onlineVisitsCount,
            'total' => (float)$onlineVisitsTotal
        ],
        'marketplace' => [
            'count' => (int)($marketplace['count'] ?? 0),
            'total' => (float)($marketplace['total'] ?? 0)
        ],
        'delivery' => [
            'count' => (int)($delivery['count'] ?? 0),
            'total' => (float)($delivery['total'] ?? 0)
        ]
    ];
}

#[Route('/admin/note/delete/{id}', name: 'admin_delete_note', methods: ['POST'])]
public function deleteNote(
    EntityManagerInterface $em,
    Request $request,
    RevenueNote $note
): Response {
    // Check CSRF token for security
    $submittedToken = $request->request->get('_token');
    if (!$this->isCsrfTokenValid('delete-note', $submittedToken)) {
        throw $this->createAccessDeniedException('Invalid CSRF token');
    }

    // Verify the note belongs to the current admin
    if ($note->getAdmin() !== $this->getUser()) {
        throw $this->createAccessDeniedException('You can only delete your own notes');
    }

    $em->remove($note);
    $em->flush();

    $this->addFlash('success', 'Note deleted successfully');
    return $this->redirectToRoute('admin_revenue');
}
#[Route('/admin/note/edit/{id}', name: 'admin_edit_note', methods: ['POST'])]
public function editNote(
    Request $request,
    EntityManagerInterface $em,
    RevenueNote $note
): Response {
    // Vérification de sécurité
    if ($note->getAdmin() !== $this->getUser()) {
        throw $this->createAccessDeniedException('You can only edit your own notes');
    }

    $newContent = $request->request->get('note_content');
    if (!empty($newContent)) {
        $note->setContent($newContent);
        $em->flush();
        $this->addFlash('success', 'Note updated successfully');
    }

    return $this->redirectToRoute('admin_revenue');
}
}

