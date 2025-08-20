<?php
namespace App\Service;

use App\Entity\Notification;
use App\Entity\User;
use App\Entity\OnlineVisit;
use Doctrine\ORM\EntityManagerInterface;

class NotificationService
{
    private $em;

    public function __construct(EntityManagerInterface $em)
    {
        $this->em = $em;
    }

    public function sendNotification(User $user, string $title, string $content, ?OnlineVisit $onlineVisit = null): Notification
    {
        $notification = new Notification();
        $notification->setUser($user)
            ->setTitle($title)
            ->setContent($content);
        
        if ($onlineVisit !== null) {
            $notification->setOnlineVisit($onlineVisit);
        }
        
        // Persist et flush la notification
        $this->em->persist($notification);
        // Note: Le flush est fait dans le contrôleur
        
        return $notification;
    }
}