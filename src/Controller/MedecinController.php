<?php

namespace App\Controller;

use App\Entity\Consultation;
use App\Entity\Message;
use App\Entity\OnlineVisit;
use App\Entity\User;
use App\Form\MessageType;
use App\Form\OnlineVisitType;
use App\Service\NotificationService;
use App\Repository\UserRepository;
use App\Repository\OnlineVisitRepository;
use App\Repository\ConsultationRepository;
use App\Repository\EducationalContentRepository;
use App\Entity\EducationalContent;
use App\Form\EducationalContentType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Security;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\String\Slugger\SluggerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\HttpFoundation\File\Exception\FileException;

final class MedecinController extends AbstractController
{
    private CsrfTokenManagerInterface $csrfTokenManager;
    private EntityManagerInterface $em;
    private NotificationService $notifier;

    public function __construct(
        CsrfTokenManagerInterface $csrfTokenManager,
        EntityManagerInterface $em,
        NotificationService $notifier
    ) {
        $this->csrfTokenManager = $csrfTokenManager;
        $this->em = $em;
        $this->notifier = $notifier;
    }

    #[Route('/medecin/dashboard', name: 'medecin_dashboard')]
public function dashboard(ConsultationRepository $consultationRepo, OnlineVisitRepository $onlineVisitRepo): Response
{
    $this->denyAccessUnlessGranted('ROLE_MEDECIN');
    $doctor = $this->getUser();

    // 1. Prochain rendez-vous
    $nextAppointment = $onlineVisitRepo->findNextAppointment($doctor);
    $timeUntilNextVisit = null;
    if ($nextAppointment) {
        $now = new \DateTime();
        $timeUntilNextVisit = $now->diff($nextAppointment->getScheduledAt());
    }

    // 2. Statistiques des visites en ligne (7 derniers jours)
    $onlineVisitsStats = $onlineVisitRepo->getWeeklyStats($doctor);

    // 3. Nombre de consultations aujourd'hui
    $todayConsultations = $consultationRepo->countTodayConsultations($doctor);

    // 4. Derniers messages non lus
    $unreadMessages = $consultationRepo->countUnreadMessages($doctor);

    return $this->render('doctor/dashboard_medecin.html.twig', [
        'next_appointment' => $nextAppointment,
        'time_until_next' => $timeUntilNextVisit,
        'online_visits_stats' => $onlineVisitsStats,
        'today_consultations' => $todayConsultations,
        'unread_messages' => $unreadMessages,
    ]);
}

    #[Route('/medecin/consultations', name: 'medecin_consultations')]
public function consultationsList(EntityManagerInterface $em): Response
{
    $this->denyAccessUnlessGranted('ROLE_MEDECIN');
    $user = $this->getUser();

    $consultations = $em->getRepository(Consultation::class)->findAll();
    $unreadMessages = [];

    foreach ($consultations as $consultation) {
        foreach ($consultation->getMessages() as $message) {
            if ($message->getReceiver() === $user && !$message->isRead()) {
                $unreadMessages[] = $consultation->getId();
                break; // Un seul message non lu suffit à marquer la consultation
            }
        }
    }

    return $this->render('doctor/consultations_list.html.twig', [
        'consultations' => $consultations,
        'unreadMessages' => $unreadMessages,
    ]);
}


#[Route('/medecin/consultation/{id}', name: 'medecin_consultation_detail')]
public function consultationDetail(
    Request $request,
    EntityManagerInterface $em,
    Consultation $consultation,
    Security $security,
    SluggerInterface $slugger
): Response {
    $this->denyAccessUnlessGranted('ROLE_MEDECIN');
    $user = $security->getUser();

    // Récupérer toutes les consultations pour la sidebar
    $allConsultations = $em->getRepository(Consultation::class)->findAll();
    
    // Marquer TOUS les messages non lus de CETTE consultation comme lus
    foreach ($consultation->getMessages() as $message) {
        if ($message->getReceiver() === $user && !$message->isRead()) {
            $message->setIsRead(true);
            $em->persist($message);
        }
    }
    $em->flush();

    // Trouver les consultations avec messages non lus pour la sidebar
    $unreadMessages = [];
    foreach ($allConsultations as $consult) {
        foreach ($consult->getMessages() as $msg) {
            if ($msg->getReceiver() === $user && !$msg->isRead()) {
                $unreadMessages[] = $consult->getId();
                break;
            }
        }
    }
    // Création du formulaire
    $message = new Message();
    $form = $this->createForm(MessageType::class, $message);
    $form->handleRequest($request);

    if ($form->isSubmitted() && $form->isValid()) {
        $message->setConsultation($consultation);
        $message->setSender($user);
        $message->setCreatedAt(new \DateTime());

        // Déterminer le destinataire en fonction du rôle
        $receiver = null;
        if (in_array('ROLE_MEDECIN', $user->getRoles())) {
            // Si l'expéditeur est un médecin, le destinataire est le patient
            $receiver = $consultation->getPatient();
        } else {
            // Sinon (patient), le destinataire est le médecin associé à la consultation
            $receiver = $em->getRepository(User::class)->findOneBy(['roles' => ['ROLE_MEDECIN']]);
        }

        if (!$receiver) {
            throw new \RuntimeException('Could not determine message receiver');
        }

        $message->setReceiver($receiver);

        // Gestion de l'image
        $imageFile = $form->get('image')->getData();
        if ($imageFile) {
            $originalFilename = pathinfo($imageFile->getClientOriginalName(), PATHINFO_FILENAME);
            $safeFilename = $slugger->slug($originalFilename);
            $newFilename = $safeFilename . '-' . uniqid() . '.' . $imageFile->guessExtension();

            try {
                $imageFile->move(
                    $this->getParameter('uploads_directory'),
                    $newFilename
                );
                $message->setImage($newFilename);
            } catch (FileException $e) {
                $this->addFlash('danger', 'Erreur lors de l\'upload de l\'image.');
            }
        }

        $em->persist($message);
        $em->flush();

        // Marquer les messages comme lus après envoi
        foreach ($consultation->getMessages() as $msg) {
            if ($msg->getReceiver() === $user && !$msg->isRead()) {
                $msg->setIsRead(true);
                $em->persist($msg);
            }
        }
        $em->flush();

        return $this->redirectToRoute('medecin_consultation_detail', ['id' => $consultation->getId()]);
    }

    
foreach ($allConsultations as $consult) {
    foreach ($consult->getMessages() as $msg) {
        if ($msg->getReceiver() === $user && !$msg->isRead()) {
            $msg->setIsRead(true);
            $em->persist($msg);
        }
    }
}
$em->flush();
    return $this->render('doctor/consultation_detail.html.twig', [
        'consultation' => $consultation,
        'consultations' => $allConsultations,
        'messages' => $consultation->getMessages(),
        'form' => $form->createView(),
        'unreadMessages' => $unreadMessages,
    ]);
}
    #[Route('/consultation/send-analysis', name: 'send_analysis_to_patient', methods: ['POST'])]
public function sendAnalysisToPatient(Request $request): JsonResponse
{
    $csrfToken = $request->headers->get('X-CSRF-TOKEN');
    if (!$this->csrfTokenManager->isTokenValid(new CsrfToken('send_analysis', $csrfToken))) {
        return $this->json(['success' => false, 'message' => 'Invalid CSRF token'], 400);
    }

    $data = json_decode($request->getContent(), true);
    if (!$data) {
        return $this->json(['success' => false, 'message' => 'Invalid JSON data'], 400);
    }

    $consultation = $this->em->getRepository(Consultation::class)->find($data['consultation_id'] ?? null);
    $patient = $this->em->getRepository(User::class)->find($data['patient_id'] ?? null);

    if (!$consultation || !$patient) {
        return $this->json(['success' => false, 'message' => 'Consultation or patient not found'], 404);
    }

    $message = new Message();
    $message->setConsultation($consultation);
    $message->setSender($this->getUser());
    $message->setReceiver($patient); 
    $message->setContent("AI Diagnosis:\n- Skin Infections: " . $data['model_8_class'] . "\n- Skin Diseases: " . $data['model_15_class'] . "\n\nDescription:\n" . ($data['description'] ?? ''));
    $message->setImage(null);
    $message->setCreatedAt(new \DateTime());
    $this->em->persist($message);

    $ordonnanceMessage = new Message();
    $ordonnanceMessage->setConsultation($consultation);
    $ordonnanceMessage->setSender($this->getUser());
    $ordonnanceMessage->setReceiver($patient); 
    $ordonnanceMessage->setContent("Prescription:\n" . $data['ordonnance']);
    $ordonnanceMessage->setImage(null);
    $ordonnanceMessage->setCreatedAt(new \DateTime());
    $this->em->persist($ordonnanceMessage);

    $this->em->flush();

    return $this->json(['success' => true]);
}

#[Route('/medecin/calendrier', name: 'medecin_calendrier', methods: ['GET', 'POST'])]
public function calendrier(
    Request $request,
    ConsultationRepository $consultationRepository,
    EntityManagerInterface $em,
    Security $security,
    NotificationService $notificationService,
    UrlGeneratorInterface $urlGenerator
): Response {
    
    if ($request->isMethod('POST')) {
        $data = $request->request->all();
        
        try {
            // Validation des données
            if (empty($data['scheduledAt']) || empty($data['subject']) || empty($data['meetingLink']) || empty($data['patientId'])) {
                throw new \Exception('All required fields must be filled');
            }

            $visit = new OnlineVisit();
            $visit->setScheduledAt(new \DateTime($data['scheduledAt']));
            $visit->setSubject($data['subject']);
            $visit->setNote($data['notes'] ?? null);
            $visit->setMeetingLink($data['meetingLink']);
            $visit->setIsPaid(false);
            
            $patient = $em->getRepository(User::class)->find($data['patientId']);
            if (!$patient) {
                throw new \Exception('Patient not found');
            }
            $visit->setPatient($patient);
            
            $doctor = $security->getUser();
            $visit->setDoctor($doctor);

            $em->persist($visit);
            $em->flush(); // IMPORTANT: flush avant de générer l'URL
            
            // Génération du lien de paiement
            $paymentLink = $urlGenerator->generate('payment_consultation', 
                ['id' => $visit->getId()], 
                UrlGeneratorInterface::ABSOLUTE_URL
            );
        
            $notification = $notificationService->sendNotification(
                $patient,
                'New scheduled consultation',
                sprintf(
                    'You have a scheduled consultation on %s with Dr. %s. Subject: %s. Link: %s\n\nYou must complete the payment before you can join the consultation: %s',
                    $visit->getScheduledAt()->format('d/m/Y H:i'),
                    $doctor->getFirstname(),
                    $visit->getSubject(),
                    $visit->getMeetingLink(),
                    $paymentLink
                ),
                $visit
            );
            
            $em->persist($notification);
            $em->flush();

            $this->addFlash('success', 'Consultation successfully scheduled and notification sent to the patient!');
            return $this->redirectToRoute('medecin_calendrier');

        } catch (\Exception $e) {
            $this->addFlash('error', 'Error: ' . $e->getMessage());
        }
    }
    // Récupérer les données pour l'affichage
    $patientsData = $consultationRepository->findAllPatients();
    
    $patients = array_map(function($patient) {
        return [
            'id' => $patient['id'],
            'firstname' => $patient['firstname'],
            'lastname' => $patient['lastname']
        ];
    }, $patientsData);

    $existingAppointments = $em->getRepository(OnlineVisit::class)
        ->createQueryBuilder('ov')
        ->where('ov.scheduledAt >= :now')
        ->setParameter('now', new \DateTime())
        ->orderBy('ov.scheduledAt', 'ASC')
        ->getQuery()
        ->getResult();

    return $this->render('doctor/calendr.html.twig', [
        'patients' => $patients,
        'existingAppointments' => $existingAppointments,
        'appointmentsJson' => json_encode(array_map(function($appointment) {
            return [
                'title' => 'Consultation with ' . $appointment->getPatient()->getFirstname(),
                'start' => $appointment->getScheduledAt()->format('Y-m-d\TH:i:s'),
                'color' => '#10b981',
                'extendedProps' => [
                    'patient' => $appointment->getPatient()->getFirstname() . ' ' . $appointment->getPatient()->getLastname(),
                    'subject' => $appointment->getSubject(),
                    'link' => $appointment->getMeetingLink()
                ]
            ];
        }, $existingAppointments))
    ]);
}
#[Route('/medecin/online_visits', name: 'medecin_online_visits')]
public function onlineVisits(
    Request $request,
    EntityManagerInterface $em,
    Security $security
): Response {
    $doctor = $security->getUser();
    
    // Récupérer les patients distincts qui ont des visites avec ce médecin
    $patients = $em->getRepository(OnlineVisit::class)
        ->createQueryBuilder('v')
        ->select('DISTINCT IDENTITY(v.patient) as id, p.firstname, p.lastname')
        ->join('v.patient', 'p')
        ->where('v.doctor = :doctor')
        ->setParameter('doctor', $doctor)
        ->orderBy('p.firstname', 'ASC')
        ->getQuery()
        ->getResult();

    // Créer la requête de base pour les visites
    $qb = $em->getRepository(OnlineVisit::class)
        ->createQueryBuilder('v')
        ->join('v.patient', 'p')
        ->where('v.doctor = :doctor')
        ->setParameter('doctor', $doctor)
        ->orderBy('v.scheduledAt', 'DESC');

    // Appliquer les filtres
    $dateFilter = $request->query->get('date_filter');
    if ($dateFilter === 'today') {
        $todayStart = new \DateTime('today');
        $todayEnd = new \DateTime('tomorrow');
        $qb->andWhere('v.scheduledAt BETWEEN :start AND :end')
           ->setParameter('start', $todayStart)
           ->setParameter('end', $todayEnd);
    } elseif ($dateFilter === 'future') {
        $qb->andWhere('v.scheduledAt > :now')
           ->setParameter('now', new \DateTime());
    } elseif ($dateFilter === 'past') {
        $qb->andWhere('v.scheduledAt < :now')
           ->setParameter('now', new \DateTime());
    }

    $patientFilter = $request->query->get('patient_filter');
    if ($patientFilter) {
        $qb->andWhere('v.patient = :patient')
           ->setParameter('patient', $patientFilter);
    }

    $onlineVisits = $qb->getQuery()->getResult();

    return $this->render('doctor/online_visits.html.twig', [
        'onlineVisits' => $onlineVisits,
        'patients' => $patients,
    ]);
}
    #[Route('/doctor/education', name: 'doctor_education_index')]
    public function index(EducationalContentRepository $repo)
    {
        $contents = $repo->findAll();
        return $this->render('doctor/education.html.twig', [
            'contents' => $contents,
        ]);
    }

    #[Route('/doctor/education/add', name: 'doctor_education_add')]
    public function add(Request $request, EntityManagerInterface $em)
    {
        $content = new EducationalContent();
        $form = $this->createForm(EducationalContentType::class, $content);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $content->setDoctor($this->getUser());
            $content->setCreatedAt(new \DateTime());

            $file = $form['file']->getData();
            if ($file) {
                $newFilename = uniqid() . '.' . $file->guessExtension();
                try {
                    $file->move($this->getParameter('educational_directory'), $newFilename);
                    $content->setPath($newFilename);
                } catch (FileException $e) {
                    $this->addFlash('error', 'Erreur de téléchargement');
                }
            }

            $em->persist($content);
            $em->flush();

            $this->addFlash('success', 'Contenu ajouté avec succès.');
            return $this->redirectToRoute('doctor_education_index');
        }

        return $this->render('doctor/addeducation.html.twig', [
            'form' => $form->createView(),
        ]);
    }

    #[Route('/doctor/education/edit/{id}', name: 'doctor_education_edit')]
    public function edit(EducationalContent $content, Request $request, EntityManagerInterface $em)
    {
        $form = $this->createForm(EducationalContentType::class, $content);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $file = $form['file']->getData();
            if ($file) {
                $newFilename = uniqid() . '.' . $file->guessExtension();
                $file->move($this->getParameter('educational_directory'), $newFilename);
                $content->setPath($newFilename);
            }

            $content->setUpdatedAt(new \DateTime());
            $em->flush();

            $this->addFlash('success', 'Contenu mis à jour.');
            return $this->redirectToRoute('doctor_education_index');
        }

        return $this->render('doctor/editeducation.html.twig', [
            'form' => $form->createView(),
            'content' => $content,
        ]);
    }

    #[Route('/doctor/education/delete/{id}', name: 'doctor_education_delete')]
    public function delete(EducationalContent $content, EntityManagerInterface $em)
    {
        $em->remove($content);
        $em->flush();
        $this->addFlash('success', 'Contenu supprimé.');
        return $this->redirectToRoute('doctor_education_index');
    }
}
