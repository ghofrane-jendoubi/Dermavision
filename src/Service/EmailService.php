<?php

namespace App\Service;

use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;

class EmailService
{
    private $mailer;
    private $logger;

    public function __construct(MailerInterface $mailer, LoggerInterface $logger)
    {
        $this->mailer = $mailer;
        $this->logger = $logger;
    }

    public function sendOrderConfirmationEmail(string $emailAddress): bool
{
    try {
        $email = (new Email())
            ->from('ghofranejendoubi3@gmail.com')
            ->to($emailAddress)
            ->subject('Confirmation de commande #'.uniqid())
            ->text('Merci pour votre commande sur DermaVision!')
            ->html('<p>Merci pour votre commande sur <strong>DermaVision</strong>!</p>');

        $this->mailer->send($email);
        $this->logger->info('Email envoyé à '.$emailAddress);
        return true;
    } catch (\Exception $e) {
        $this->logger->error('ERREUR EMAIL: '.$e->getMessage());
        return false;
    }
}
}