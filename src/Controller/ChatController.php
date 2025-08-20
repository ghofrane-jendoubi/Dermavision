<?php

namespace App\Controller;

use App\Service\DermaBotService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Annotation\Route;

class ChatController extends AbstractController
{
    #[Route('/chat', name: 'app_chat')]
    public function index(): Response
    {
        return $this->render('User/chat.html.twig');
    }

    #[Route('/chat/send', name: 'chat_send', methods: ['POST'])]
    public function sendMessage(Request $request, DermaBotService $dermaBot): JsonResponse
    {
        $userMessage = $request->request->get('message');
        
        if (empty($userMessage)) {
            return $this->json(['error' => 'Empty message'], 400);
        }

        $botResponse = $dermaBot->generateResponse($userMessage);
        
        return $this->json([
            'response' => $botResponse,
            'timestamp' => (new \DateTime())->format('M j, g:i a')
        ]);
    }
}