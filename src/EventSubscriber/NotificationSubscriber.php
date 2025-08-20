<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use App\Repository\NotificationRepository;
use Symfony\Component\Security\Core\Security;
use Symfony\Component\HttpFoundation\Request;

class NotificationSubscriber implements EventSubscriberInterface
{
    private $notificationRepository;
    private $security;

    public function __construct(NotificationRepository $notificationRepository, Security $security)
    {
        $this->notificationRepository = $notificationRepository;
        $this->security = $security;
    }

    public static function getSubscribedEvents()
    {
        return [
            KernelEvents::CONTROLLER => 'onKernelController',
        ];
    }

    public function onKernelController(ControllerEvent $event)
    {
        $request = $event->getRequest();
        $user = $this->security->getUser();
        
        // Ne pas traiter les requêtes API ou AJAX
        if ($request->isXmlHttpRequest() || str_starts_with($request->getPathInfo(), '/api/')) {
            return;
        }

        if ($user) {
            $unreadCount = $this->notificationRepository->count([
                'user' => $user,
                'isRead' => false,
            ]);
            
            // Ajoute la variable à tous les templates automatiquement
            $request->attributes->set('_unreadCount', $unreadCount);
        } else {
            $request->attributes->set('_unreadCount', 0);
        }
    }
}