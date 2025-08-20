<?php

namespace App\Service;

use Symfony\Component\HttpFoundation\RequestStack;

class UserSessionService
{
    private $session;

    public function __construct(RequestStack $requestStack)
    {
        // Access the session from the request stack
        $this->session = $requestStack->getCurrentRequest()->getSession();
    }

    public function setUserSession($userId)
    {
        // Store the user ID in the session
        $this->session->set('user_id', $userId);
    }

    public function getUserSession()
    {
        // Retrieve the user ID from the session
        return $this->session->get('user_id');
    }

    public function clearUserSession()
    {
        // Remove user ID from session
        $this->session->remove('user_id');
    }
}
