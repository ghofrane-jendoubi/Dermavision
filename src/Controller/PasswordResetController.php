<?php
// src/Controller/PasswordResetController.php

namespace App\Controller;

use App\Entity\User;
use App\Entity\PasswordResetToken;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Psr\Log\LoggerInterface;

class PasswordResetController extends AbstractController
{
    #[Route('/forgot-password', name: 'app_forgot_password', methods: ['POST'])]
public function forgotPassword(
    Request $request,
    EntityManagerInterface $em,
    MailerInterface $mailer,
    UrlGeneratorInterface $router,
    CsrfTokenManagerInterface $csrfTokenManager,
    LoggerInterface $logger
): Response {
    // Debug 1: Vérification réception requête
    $logger->debug('ForgotPassword Request', ['data' => $request->request->all()]);

    $email = $request->request->get('email');
    $submittedToken = $request->request->get('_csrf_token');

    // Debug 2: Vérification CSRF
    if (!$csrfTokenManager->isTokenValid(new CsrfToken('forgot_password', $submittedToken))) {
        $logger->error('Invalid CSRF Token', ['token' => $submittedToken]);
        $this->addFlash('error', 'Invalid CSRF token.');
        return $this->redirectToRoute('app_home');
    }

    // Debug 3: Recherche utilisateur
    $user = $em->getRepository(User::class)->findOneBy(['email' => $email]);
    $logger->debug('User search', ['email' => $email, 'found' => $user !== null]);

    if (!$user) {
        $logger->debug('No user found for email', ['email' => $email]);
        $this->addFlash('success', 'If an account exists with this email, a reset link has been sent.');
        return $this->redirectToRoute('app_home');
    }

    // Debug 4: Génération token
    $token = bin2hex(random_bytes(32));
    $logger->debug('Token generated', ['token' => $token]);

    $passwordResetToken = new PasswordResetToken();
    $passwordResetToken->setUser($user)
        ->setToken($token)
        ->setExpiresAt(new \DateTime('+1 hour'));

    $em->persist($passwordResetToken);
    $em->flush();

    // Debug 5: Génération URL
    $resetUrl = $router->generate('app_reset_password', ['token' => $token], UrlGeneratorInterface::ABSOLUTE_URL);
    $logger->debug('Reset URL generated', ['url' => $resetUrl]);

    // Debug 6: Préparation email
    $emailMessage = (new Email())
        ->from('ghofranejendoubi3@gmail.com')
        ->to($user->getEmail())
        ->subject('Password Reset Request')
        ->html($this->renderView('emails/reset_password.html.twig', [
            'resetUrl' => $resetUrl
        ]));

    // Debug 7: Envoi email
    try {
        $mailer->send($emailMessage);
        $logger->info('Email sent successfully', ['to' => $user->getEmail()]);
        file_put_contents(
            'var/log/email_success.log', 
            date('Y-m-d H:i:s')." - Sent to ".$user->getEmail()."\n", 
            FILE_APPEND
        );
    } catch (\Throwable $e) {
        $logger->error('Email sending failed', [
            'error' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ]);
        $this->addFlash('error', 'Error sending email. Please try again.');
        return $this->redirectToRoute('app_home');
    }

    $this->addFlash('success', 'If an account exists with this email, a reset link has been sent.');
    return $this->redirectToRoute('app_home');
}
    #[Route('/reset-password/{token}', name: 'app_reset_password', methods: ['GET', 'POST'])]
    public function resetPassword(
        string $token,
        Request $request,
        EntityManagerInterface $em,
        UserPasswordHasherInterface $passwordHasher
    ): Response
    {
        $passwordResetRepo = $em->getRepository(PasswordResetToken::class);
        $passwordReset = $passwordResetRepo->findOneBy(['token' => $token]);

        if (!$passwordReset || $passwordReset->getExpiresAt() < new \DateTime()) {
            $this->addFlash('error', 'Token is invalid or expired.');
            return $this->redirectToRoute('app_home');
        }

        $user = $passwordReset->getUser();

        $form = $this->createFormBuilder()
            ->add('plainPassword', \Symfony\Component\Form\Extension\Core\Type\PasswordType::class, [
                'label' => 'New Password',
                'attr' => ['autocomplete' => 'new-password'],
            ])
            ->getForm();

        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $newPassword = $form->get('plainPassword')->getData();
            $hashedPassword = $passwordHasher->hashPassword($user, $newPassword);
            $user->setPassword($hashedPassword);

            $em->remove($passwordReset);
            $em->flush();

            $this->addFlash('success', 'Password updated successfully! You can now log in.');
            return $this->redirectToRoute('app_login');
        }

        return $this->render('security/reset_password.html.twig', [
            'resetForm' => $form->createView(),
        ]);
    }
}