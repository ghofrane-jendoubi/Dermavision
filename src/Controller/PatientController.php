<?php

namespace App\Controller;

use App\Entity\OnlineVisit;
use App\Entity\User;
use App\Repository\EducationalContentRepository;
use App\Repository\NotificationRepository;
use App\Service\PaymentService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Security;

final class PatientController extends AbstractController
{
    #[Route('/patient/dashboard', name: 'patient_dashboard')]
public function dashboard(
    NotificationRepository $notificationRepository,
    Security $security
): Response {
    $user = $security->getUser();
    
    // Récupérer seulement les notifications non lues pour le compteur
    $unreadNotifications = $notificationRepository->findBy([
        'user' => $user,
        'isRead' => false
    ], ['createdAt' => 'DESC']);
    
    // Récupérer toutes les notifications pour l'affichage
    $allNotifications = $notificationRepository->findBy(
        ['user' => $user],
        ['createdAt' => 'DESC']
    );

    return $this->render('User/patient_dashboard.html.twig', [
        'notifications' => $allNotifications,
        'unreadCount' => count($unreadNotifications) // Ceci contient le nombre de notifications non lues
    ]);
}
    #[Route('/notification/read/{id}', name: 'notification_read', methods: ['POST'])]
public function markAsRead(
    int $id,
    NotificationRepository $notificationRepository,
    EntityManagerInterface $em,
    Security $security,
    Request $request
): Response {
    if (!$request->isXmlHttpRequest()) {
        return new Response(null, 400);
    }

    $user = $security->getUser();
    $notification = $notificationRepository->find($id);

    if ($notification && $notification->getUser() === $user && !$notification->getIsRead()) {
        $notification->setIsRead(true);
        $em->flush();
    }

    // Get updated unread count
    $unreadCount = $notificationRepository->count([
        'user' => $user,
        'isRead' => false,
    ]);

    return $this->json([
        'unreadCount' => $unreadCount,
        'success' => true
    ]);
}
#[Route('/patient/education', name: 'patient_education_index')]
public function education(EducationalContentRepository $repo): Response
{
    $documents = $repo->findByType('document');
    $videos = $repo->findByType('video');
    $youtubes = $repo->findByType('youtube');

    return $this->render('User/education.html.twig', [
        'documents' => $documents,
        'videos' => $videos,
        'youtubes' => $youtubes,
    ]);
}
 #[Route('/payment/consultation/{id}', name: 'payment_consultation')]
public function paymentConsultation(OnlineVisit $visit): Response
{
    $this->denyAccessUnlessGranted('ROLE_PATIENT');
    
    // Check if date has passed
    $now = new \DateTime();
    if ($visit->getScheduledAt() < $now) {
        $this->addFlash('warning', 'This consultation date has already passed. Payment is no longer available.');
        return $this->redirectToRoute('patient_dashboard');
    }
    
    if ($visit->isPaid()) {
        $this->addFlash('success', 'You have already paid for this consultation.');
        return $this->redirectToRoute('patient_dashboard');
    }
    
    $amount = 50.00;
    
    return $this->render('User/paymentconsultation.html.twig', [
        'visit' => $visit,
        'amount' => $amount,
        'stripe_public_key' => $this->getParameter('STRIPE_PUBLIC_KEY'),
    ]);
}

#[Route('/payment/process/consultation/{id}', name: 'payment_process_consultation', methods: ['POST'])]
public function processConsultationPayment(
    OnlineVisit $visit,
    Request $request,
    PaymentService $paymentService,
    EntityManagerInterface $em
): JsonResponse {
    $this->denyAccessUnlessGranted('ROLE_PATIENT');
    
    // Check if date has passed
    if ($visit->getScheduledAt() < new \DateTime()) {
        return $this->json([
            'success' => false,
            'error' => 'This consultation date has already passed. Payment is no longer possible.'
        ], 400);
    }
    
    // Patient verification
    if ($this->getUser()->getId() !== $visit->getPatient()->getId()) {
        return $this->json(['success' => false, 'error' => 'Unauthorized access'], 403);
    }

    // CSRF verification
    $submittedToken = $request->headers->get('X-CSRF-Token');
    if (!$this->isCsrfTokenValid('payment-consultation', $submittedToken)) {
        return $this->json(['success' => false, 'error' => 'Invalid CSRF token'], 403);
    }

    $data = json_decode($request->getContent(), true);
    
    try {
        $result = $paymentService->processPayment(
            $visit->getId(), 
            $data['payment_method_id'], 
            $data['amount']
        );
        
        if ($result['success']) {
            $visit->setIsPaid(true);
            $em->flush();
            
            if (isset($result['requires_action'])) {
                return $this->json([
                    'success' => true,
                    'requires_action' => true,
                    'client_secret' => $result['client_secret']
                ]);
            }
            
            return $this->json(['success' => true]);
        }
        
        return $this->json($result);
        
    } catch (\Exception $e) {
        return $this->json([
            'success' => false,
            'error' => $e->getMessage()
        ], 500);
    }
}

#[Route('/payment/success/{id}', name: 'payment_success')]
public function paymentSuccess(OnlineVisit $visit, EntityManagerInterface $em): Response
{
    $this->denyAccessUnlessGranted('ROLE_PATIENT');
    
    if (!$visit->isPaid()) {
        $visit->setIsPaid(true);
        $em->flush();
    }
    
    $this->addFlash('success', 'Payment confirmed. Your consultation is now active.');
    return $this->redirectToRoute('patient_dashboard');
}
#[Route('/patient/consultations', name: 'patient_consultations')]
public function patientConsultations(EntityManagerInterface $em, Security $security): Response
{
    $this->denyAccessUnlessGranted('ROLE_PATIENT');
    
    $user = $security->getUser();
    $onlineVisits = $em->getRepository(OnlineVisit::class)->findBy(
        ['patient' => $user],
        ['scheduledAt' => 'DESC']
    );

    return $this->render('User/patient_consultations.html.twig', [
        'onlineVisits' => $onlineVisits,
    ]);
}
}
