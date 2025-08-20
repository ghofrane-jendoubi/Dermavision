<?php
// src/Controller/RegistrationController.php

namespace App\Controller;

use App\Entity\User;
use App\Form\RegistrationFormType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Annotation\Route;
use App\Form\ProfileFormType;
use Symfony\Component\Security\Core\Security;
class RegistrationController extends AbstractController
{
    #[Route('/register', name: 'app_register')]
    public function register(
        Request $request,
        UserPasswordHasherInterface $passwordHasher,
        EntityManagerInterface $em
    ): Response {
        $user = new User();
        $form = $this->createForm(RegistrationFormType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $user->setPassword(
                $passwordHasher->hashPassword($user, $form->get('plainPassword')->getData())
            );
            $user->setRoles(['ROLE_PATIENT']); // par défaut, tout inscrit est un patient
            $em->persist($user);
            $em->flush();

            // Redirection vers la même page home après inscription
            return $this->redirectToRoute('app_home');
        }

        // Ne jamais afficher directement la page register, on redirige avec erreur
        return $this->redirectToRoute('app_home');
    }
    #[Route('patient/profile/edit', name: 'app_profile_edit')]
    public function editProfile(
        Request $request,
        EntityManagerInterface $em,
        UserPasswordHasherInterface $passwordHasher,
        Security $security
    ): Response {
        /** @var User $user */
        $user = $security->getUser();
        
        $form = $this->createForm(ProfileFormType::class, $user);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            // Gestion du mot de passe si modifié
            if ($form->get('plainPassword')->getData()) {
                $user->setPassword(
                    $passwordHasher->hashPassword(
                        $user,
                        $form->get('plainPassword')->getData()
                    )
                );
            }

            $em->flush();
            $this->addFlash('success', 'Profile updated successfully!');
            return $this->redirectToRoute('app_profile_edit');
        }

        return $this->render('User/profil_edit.html.twig', [
            'profileForm' => $form->createView(),
        ]);
    }

    #[Route('patient/profile/delete', name: 'app_profile_delete', methods: ['POST'])]
    public function deleteProfile(
        Request $request,
        EntityManagerInterface $em,
        Security $security
    ): Response {
        /** @var User $user */
        $user = $security->getUser();
        
        if ($this->isCsrfTokenValid('delete-profile', $request->request->get('_token'))) {
            // Déconnecter l'utilisateur avant suppression
            $security->logout(false);
            
            $em->remove($user);
            $em->flush();
            
            $this->addFlash('success', 'Your account has been deleted successfully.');
            return $this->redirectToRoute('app_home');
        }

        $this->addFlash('error', 'Invalid CSRF token.');
        return $this->redirectToRoute('app_profile_edit');
    }
}
