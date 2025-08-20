<?php
namespace App\Controller;

use App\Entity\Consultation;
use App\Entity\Message;
use App\Entity\User;
use App\Form\MessageType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Core\Security;
use Symfony\Component\String\Slugger\SluggerInterface;

class ConsultationController extends AbstractController
{
    #[Route('/consultation', name: 'consultation')]
    public function consultation(
        Request $request,
        EntityManagerInterface $em,
        Security $security,
        SluggerInterface $slugger
    ): Response {
        $user = $security->getUser();
        $this->denyAccessUnlessGranted('ROLE_PATIENT');

        $conn = $em->getConnection();
$sql = "SELECT * FROM user WHERE JSON_CONTAINS(roles, '\"ROLE_MEDECIN\"') = 1 LIMIT 1";

// executeQuery() exécute la requête et renvoie un objet Result
$result = $conn->executeQuery($sql);

// Récupère la ligne
$medecinData = $result->fetch(); // ou fetchAssociative() si possible

if (!$medecinData) {
    throw $this->createNotFoundException('Médecin introuvable.');
}

$medecin = $em->getRepository(User::class)->find($medecinData['id']);



        if (!$medecin) {
            throw $this->createNotFoundException('Médecin introuvable en base.');
        }

        // Récupérer ou créer une consultation unique pour ce patient
        $consultation = $em->getRepository(Consultation::class)->findOneBy(['patient' => $user]);

        if (!$consultation) {
            $consultation = new Consultation();
            $consultation->setPatient($user);
            $em->persist($consultation);
            // Pas de flush ici, on flush plus tard
        }

        // Préparation formulaire message
        $message = new Message();
        $form = $this->createForm(MessageType::class, $message);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $message->setConsultation($consultation);
            $message->setSender($user);
            $message->setReceiver($medecin);
            $message->setCreatedAt(new \DateTime());

            // Gestion upload image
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
                    // Optionnel : retour ou gestion erreur plus précise
                }
            }

            $em->persist($message);
            $em->flush();

            return $this->redirectToRoute('consultation');
        }

        return $this->render('User/consultation.html.twig', [
            'form' => $form->createView(),
            'messages' => $consultation->getMessages(),
            'doctor' => $medecin,
        ]);
    }
}
